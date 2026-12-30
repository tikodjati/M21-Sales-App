<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\VisitScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('filter', 'all');
        $salesId = $request->query('sales_id');
        $rawDate = trim((string) $request->query('date', ''));

        $tz = VisitScheduleService::TIMEZONE;
        $todayJakarta = Carbon::now($tz);
        $todayDateStr = $todayJakarta->toDateString();
        $yesterdayDateStr = $todayJakarta->copy()->subDay()->toDateString();

        $selectedDate = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
            try {
                $selectedDate = Carbon::createFromFormat('Y-m-d', $rawDate, $tz)->toDateString();
            } catch (\Throwable) {
                $selectedDate = null;
            }
        }

        $query = Order::with(['store', 'user', 'payment', 'items', 'returns'])->latest();

        if (!empty($salesId)) {
            $query->where('user_id', (int) $salesId);
        }

        if ($selectedDate !== null) {
            $startUtc = Carbon::createFromFormat('Y-m-d', $selectedDate, $tz)->startOfDay()->utc();
            $endUtc = Carbon::createFromFormat('Y-m-d', $selectedDate, $tz)->endOfDay()->utc();
            $query->whereBetween('created_at', [$startUtc, $endUtc]);
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(order_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(notes, \'\')) LIKE ?', [$pattern])
                    ->orWhereHas('store', function ($sq) use ($pattern) {
                        $sq->whereRaw('LOWER(store_name) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(COALESCE(store_code, \'\')) LIKE ?', [$pattern]);
                    });
            });
        }

        $today = $todayDateStr;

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

        // Hitung akumulasi Value PO pada tanggal yang dipilih (atau seluruh filter aktif) + PO hari ini (WIB)
        $summaryOrders = (clone $query)->get();
        $activeSummaryOrders = $summaryOrders->where('order_status', '!=', 'cancelled');
        $filteredPoGross = round((float) $activeSummaryOrders->sum('total_amount'), 2);
        $filteredPoReturns = round((float) $activeSummaryOrders->sum(fn (Order $o) => $o->approvedFinancialReturnTotal()), 2);
        $filteredPoNet = max(0.0, round($filteredPoGross - $filteredPoReturns, 2));
        $filteredActiveCount = $activeSummaryOrders->count();
        $filteredCancelledCount = $summaryOrders->where('order_status', 'cancelled')->count();

        $todayStartUtc = Carbon::createFromFormat('Y-m-d', $todayDateStr, $tz)->startOfDay()->utc();
        $todayEndUtc = Carbon::createFromFormat('Y-m-d', $todayDateStr, $tz)->endOfDay()->utc();
        $todayOrdersQuery = Order::with('returns')
            ->where('order_status', '!=', 'cancelled')
            ->whereBetween('created_at', [$todayStartUtc, $todayEndUtc]);
        if (!empty($salesId)) {
            $todayOrdersQuery->where('user_id', (int) $salesId);
        }
        $todayOrdersCollection = $todayOrdersQuery->get();
        $todayPoGross = round((float) $todayOrdersCollection->sum('total_amount'), 2);
        $todayPoReturns = round((float) $todayOrdersCollection->sum(fn (Order $o) => $o->approvedFinancialReturnTotal()), 2);
        $todayPoNet = max(0.0, round($todayPoGross - $todayPoReturns, 2));
        $todayPoCount = $todayOrdersCollection->count();

        $poSummary = [
            'selected_date' => $selectedDate,
            'selected_date_label' => $selectedDate
                ? Carbon::createFromFormat('Y-m-d', $selectedDate, $tz)->format('d M Y')
                : 'Semua Tanggal',
            'today_date' => $todayDateStr,
            'today_date_label' => $todayJakarta->format('d M Y'),
            'yesterday_date' => $yesterdayDateStr,
            'filtered_value' => $filteredPoNet,
            'filtered_returns' => $filteredPoReturns,
            'filtered_active_count' => $filteredActiveCount,
            'filtered_cancelled_count' => $filteredCancelledCount,
            'today_value' => $todayPoNet,
            'today_returns' => $todayPoReturns,
            'today_active_count' => $todayPoCount,
        ];

        $orders = $query->paginate(15)->withQueryString();
        $salesUsers = User::where('role', 'sales')->orderBy('name')->get();

        return view('admin.orders.index', compact(
            'orders',
            'salesUsers',
            'search',
            'filter',
            'salesId',
            'selectedDate',
            'poSummary'
        ));
    }

    public function show(Order $order)
    {
        $order->load(['store', 'user', 'payment', 'items.product', 'returns.items.product', 'returns.user', 'returns.approver']);

        $approvedDeduction = $order->approvedReturnDeduction();
        $approvedReturnTotal = $order->approvedReturnTotal();
        $netTotal = $order->netAmount();
        $paid = $order->effectivePaidAmount();
        $remaining = $order->remainingAmount();
        $isOverdue = $order->isOverdue();
        $pendingReturnsCount = $order->pendingReturnCount();

        return view('admin.orders.show', compact(
            'order',
            'approvedDeduction',
            'approvedReturnTotal',
            'netTotal',
            'paid',
            'remaining',
            'isOverdue',
            'pendingReturnsCount'
        ));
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

        if ($validated['order_status'] === 'cancelled' && $order->hasActiveReturns()) {
            return back()->with('error', 'Pesanan yang memiliki pengajuan atau riwayat retur tidak dapat dibatalkan.');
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
            $order->unsetRelation('returns');
            $newNetTotal = $order->netAmount();

            $payment = $order->payment;
            if ($payment) {
                $paid = (float) ($payment->paid_amount ?? 0);
                if ($payment->payment_status === 'paid' || $paid >= $newNetTotal) {
                    $payment->update([
                        'paid_amount' => $newNetTotal,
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

        $currentRemaining = $order->remainingAmount();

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

            $lockedOrder->setRelation('payment', $payment);
            $netTotal = $lockedOrder->netAmount();
            $alreadyPaid = $lockedOrder->effectivePaidAmount();
            $currentRemaining = $lockedOrder->remainingAmount();

            if ($payNow > $currentRemaining + 0.01) {
                return 'Nominal melebihi sisa tagihan (Rp ' . number_format($currentRemaining, 0, ',', '.') . ').';
            }

            $newPaid = min($netTotal, $alreadyPaid + $payNow);
            $newRemaining = max(0.0, $netTotal - $newPaid);
            $isFullyPaid = $newRemaining <= 0.01;

            $payment->update([
                'paid_amount' => $isFullyPaid ? $netTotal : $newPaid,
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
