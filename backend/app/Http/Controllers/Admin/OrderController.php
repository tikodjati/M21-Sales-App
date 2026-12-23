<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('filter', 'all');
        $salesId = $request->query('sales_id');

        $query = Order::with(['store', 'user', 'payment', 'items'])->latest();

        if (!empty($salesId)) {
            $query->where('user_id', (int) $salesId);
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(order_number) LIKE ?', [$pattern])
                    ->orWhereHas('store', fn ($sq) => $sq->whereRaw('LOWER(store_name) LIKE ?', [$pattern]));
            });
        }

        $today = now()->toDateString();

        switch ($filter) {
            case 'overdue':
                $query->where('order_status', '!=', 'cancelled')
                    ->whereHas('payment', function ($pq) use ($today) {
                        $pq->where('payment_status', '!=', 'paid')
                            ->where(function ($sub) use ($today) {
                                $sub->where('payment_status', 'overdue')
                                    ->orWhere(function ($t) use ($today) {
                                        $t->where('payment_method', 'tempo')
                                            ->whereNotNull('due_date')
                                            ->where('due_date', '<', $today);
                                    });
                            });
                    });
                break;
            case 'tempo':
                $query->where('order_status', '!=', 'cancelled')
                    ->whereHas('payment', fn ($pq) => $pq->where('payment_method', 'tempo')->where('payment_status', '!=', 'paid'));
                break;
            case 'transfer_pending':
                $query->where('order_status', '!=', 'cancelled')
                    ->whereHas('payment', fn ($pq) => $pq->where('payment_method', 'transfer')->where('payment_status', '!=', 'paid'));
                break;
            case 'discount':
                $query->where('order_status', '!=', 'cancelled')
                    ->whereHas('items', fn ($iq) => $iq->where('is_discount_requested', true));
                break;
            case 'paid':
                $query->where('order_status', '!=', 'cancelled')
                    ->whereHas('payment', fn ($pq) => $pq->where('payment_status', 'paid'));
                break;
            case 'cancelled':
                $query->where('order_status', 'cancelled');
                break;
        }

        $orders = $query->paginate(15)->withQueryString();
        $salesUsers = User::where('role', 'sales')->orderBy('name')->get();

        return view('admin.orders.index', compact('orders', 'salesUsers', 'search', 'filter', 'salesId'));
    }

    public function show(Order $order)
    {
        $order->load(['store', 'user', 'payment', 'items.product']);

        $payment = $order->payment;
        $total = (float) $order->total_amount;
        $paid = 0.0;
        $remaining = $total;
        $isOverdue = false;

        if ($payment) {
            $paid = $payment->payment_status === 'paid'
                ? $total
                : min($total, max(0.0, (float) ($payment->paid_amount ?? 0)));
            $remaining = max(0.0, $total - $paid);
            $isOverdue = $payment->payment_status !== 'paid' && (
                $payment->payment_status === 'overdue'
                || ($payment->payment_method === 'tempo' && $payment->due_date && now()->startOfDay()->greaterThan($payment->due_date))
            );
        }

        return view('admin.orders.show', compact('order', 'paid', 'remaining', 'isOverdue'));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $validated = $request->validate([
            'order_status' => 'required|in:approved,processing,completed,cancelled',
        ]);

        $order->load('payment');
        if (
            $validated['order_status'] === 'cancelled'
            && $order->payment
            && ($order->payment->payment_status === 'paid' || (float) ($order->payment->paid_amount ?? 0) > 0)
        ) {
            return back()->with('error', 'Pesanan yang sudah dibayar atau dicicil tidak dapat dibatalkan.');
        }

        $order->update(['order_status' => $validated['order_status']]);

        return back()->with('success', 'Status pesanan #' . $order->order_number . ' diperbarui.');
    }

    public function applyDiscount(Request $request, Order $order, OrderItem $item)
    {
        if ((int) $item->order_id !== (int) $order->id) {
            abort(404);
        }

        if ($order->order_status === 'cancelled') {
            return back()->with('error', 'Tidak dapat mengubah diskon pada pesanan yang sudah dibatalkan.');
        }

        $validated = $request->validate([
            'discount_percentage' => 'required|numeric|min:0|max:100',
        ], [
            'discount_percentage.required' => 'Persentase diskon wajib diisi.',
            'discount_percentage.min' => 'Persentase diskon minimal 0%.',
            'discount_percentage.max' => 'Persentase diskon maksimal 100%.',
        ]);

        DB::transaction(function () use ($order, $item, $validated) {
            $pct = round((float) $validated['discount_percentage'], 2);
            $rawSubtotal = (float) $item->unit_price * (int) $item->quantity;
            $discountAmount = round($rawSubtotal * ($pct / 100), 2);
            $newSubtotal = max(0.0, $rawSubtotal - $discountAmount);

            $item->update([
                'discount_percentage' => $pct,
                'discount_amount' => $discountAmount,
                'subtotal' => $newSubtotal,
            ]);

            $newGrandTotal = (float) $order->items()->sum('subtotal');
            $order->update(['total_amount' => $newGrandTotal]);

            $payment = $order->payment;
            if ($payment) {
                $paid = (float) ($payment->paid_amount ?? 0);
                if ($payment->payment_status === 'paid' || $paid >= $newGrandTotal) {
                    $payment->update([
                        'paid_amount' => $newGrandTotal,
                        'payment_status' => 'paid',
                    ]);
                }
            }
        });

        return back()->with('success', 'Diskon item berhasil diterapkan dan total pesanan diperbarui.');
    }

    public function recordPayment(Request $request, Order $order)
    {
        $order->load('payment');
        $payment = $order->payment;

        if (!$payment) {
            return back()->with('error', 'Data pembayaran pesanan tidak ditemukan.');
        }

        if ($order->order_status === 'cancelled') {
            return back()->with('error', 'Pesanan yang dibatalkan tidak dapat diproses pembayarannya.');
        }

        if ($payment->payment_status === 'paid') {
            return back()->with('error', 'Tagihan pesanan ini sudah lunas.');
        }

        $total = (float) $order->total_amount;
        $alreadyPaid = min($total, max(0.0, (float) ($payment->paid_amount ?? 0)));
        $currentRemaining = max(0.0, $total - $alreadyPaid);

        $rawAmount = preg_replace('/[^0-9]/', '', (string) $request->input('paid_amount', ''));
        $request->merge(['paid_amount' => $rawAmount === '' ? $currentRemaining : (float) $rawAmount]);

        $validated = $request->validate([
            'paid_amount' => 'required|numeric|min:1',
            'settlement_method' => 'required|in:cash,transfer',
            'settlement_note' => 'nullable|string|max:255',
        ]);

        $payNow = (float) $validated['paid_amount'];

        $errorMsg = DB::transaction(function () use ($order, $validated, $payNow) {
            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);
            $payment = \App\Models\Payment::where('order_id', $lockedOrder->id)->lockForUpdate()->first();

            if (!$payment) {
                return 'Data pembayaran pesanan tidak ditemukan.';
            }
            if ($lockedOrder->order_status === 'cancelled') {
                return 'Pesanan yang dibatalkan tidak dapat diproses pembayarannya.';
            }
            if ($payment->payment_status === 'paid') {
                return 'Tagihan pesanan ini sudah lunas.';
            }

            $total = (float) $lockedOrder->total_amount;
            $alreadyPaid = min($total, max(0.0, (float) ($payment->paid_amount ?? 0)));
            $currentRemaining = max(0.0, $total - $alreadyPaid);

            if ($payNow > $currentRemaining + 0.01) {
                return 'Nominal melebihi sisa tagihan (Rp ' . number_format($currentRemaining, 0, ',', '.') . ').';
            }

            $newPaid = min($total, $alreadyPaid + $payNow);
            $newRemaining = max(0.0, $total - $newPaid);
            $isFullyPaid = $newRemaining <= 0.01;

            $payment->update([
                'paid_amount' => $isFullyPaid ? $total : $newPaid,
                'payment_status' => $isFullyPaid ? 'paid' : $payment->payment_status,
            ]);

            $methodLabel = strtoupper($validated['settlement_method']);
            $noteText = trim((string) ($validated['settlement_note'] ?? ''));
            $payFmt = 'Rp ' . number_format($payNow, 0, ',', '.');
            $remFmt = 'Rp ' . number_format($newRemaining, 0, ',', '.');

            $log = $isFullyPaid
                ? 'Diverifikasi Lunas oleh Admin ' . $payFmt . ' (' . $methodLabel . ') pada ' . now()->format('d/m/Y H:i')
                : 'Dicatat Cicilan oleh Admin ' . $payFmt . ' (' . $methodLabel . ') pada ' . now()->format('d/m/Y H:i') . ' · Sisa: ' . $remFmt;

            if ($noteText !== '') {
                $log .= ' - ' . $noteText;
            }

            $existing = trim((string) ($lockedOrder->notes ?? ''));
            $lockedOrder->update([
                'notes' => $existing !== '' ? $existing . "\n" . $log : $log,
            ]);

            return null;
        });

        if ($errorMsg !== null) {
            return back()->with('error', $errorMsg);
        }

        return back()->with('success', 'Pembayaran pada pesanan #' . $order->order_number . ' berhasil dicatat.');
    }
}
