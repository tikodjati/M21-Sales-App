<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDiscountLog;
use App\Models\OrderItem;
use App\Models\PaymentSettlement;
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

        $query = Order::with(['store', 'user', 'payment', 'items', 'returns', 'settlements'])->latest();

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
            case 'settlement_pending':
                $query->where('order_status', '!=', 'cancelled')
                    ->whereHas('settlements', fn ($sq) => $sq->where('status', 'pending'));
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
        $order->load([
            'store',
            'user',
            'payment',
            'items.product',
            'returns.items.product',
            'returns.user',
            'returns.approver',
            'settlements.user',
            'settlements.verifier',
            'discountLogs.user',
            'discountLogs.orderItem.product',
        ]);

        $approvedDeduction = $order->approvedReturnDeduction();
        $approvedReturnTotal = $order->approvedReturnTotal();
        $netTotal = $order->netAmount();
        $paid = $order->effectivePaidAmount();
        $remaining = $order->remainingAmount();
        $overpaymentAmount = $order->overpaymentAmount();
        $isOverdue = $order->isOverdue();
        $pendingReturnsCount = $order->pendingReturnCount();
        $pendingSettlementsCount = $order->pendingSettlementCount();

        return view('admin.orders.show', compact(
            'order',
            'approvedDeduction',
            'approvedReturnTotal',
            'netTotal',
            'paid',
            'remaining',
            'overpaymentAmount',
            'isOverdue',
            'pendingReturnsCount',
            'pendingSettlementsCount'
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

        if ($validated['order_status'] === 'cancelled' && $order->pendingSettlementCount() > 0) {
            return back()->with('error', 'Pesanan yang memiliki pengajuan setoran menunggu verifikasi Admin tidak dapat dibatalkan.');
        }

        $order->update(['order_status' => $validated['order_status']]);

        return back()->with('success', 'Status pesanan #' . $order->order_number . ' diperbarui.');
    }

    public function applyDiscount(Request $request, Order $order, OrderItem $item)
    {
        if ((int) $item->order_id !== (int) $order->id) {
            abort(404);
        }

        $validated = $request->validate([
            'discount_percentage' => 'required|numeric|min:0|max:100',
            'reason' => 'nullable|string|max:255',
        ], [
            'discount_percentage.required' => 'Persentase diskon wajib diisi.',
            'discount_percentage.min' => 'Persentase diskon minimal 0%.',
            'discount_percentage.max' => 'Persentase diskon maksimal 100%.',
        ]);

        $result = DB::transaction(function () use ($order, $item, $validated) {
            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);
            $lockedItem = OrderItem::with('product')->lockForUpdate()->findOrFail($item->id);

            if ((int) $lockedItem->order_id !== (int) $lockedOrder->id) {
                return ['type' => 'error', 'message' => 'Item tidak sesuai dengan pesanan ini.'];
            }

            if ($lockedOrder->order_status === 'cancelled') {
                return ['type' => 'error', 'message' => 'Tidak dapat mengubah diskon pada pesanan yang sudah dibatalkan.'];
            }

            $qty = (int) $lockedItem->quantity;
            $unitPrice = (float) $lockedItem->unit_price;
            $oldPct = (float) $lockedItem->discount_percentage;
            $newPct = round((float) $validated['discount_percentage'], 2);

            if (abs($newPct - $oldPct) < 0.001) {
                return ['type' => 'success', 'message' => 'Persentase diskon tidak berubah.'];
            }

            $rawSubtotal = $unitPrice * $qty;
            $newDiscountAmount = round($rawSubtotal * ($newPct / 100), 2);
            $newSubtotal = max(0.0, round($rawSubtotal - $newDiscountAmount, 2));
            $netUnitPrice = $qty > 0 ? ($newSubtotal / $qty) : $unitPrice;

            // Blokir diskon yang menurunkan harga satuan bersih di bawah limit_price produk
            $product = $lockedItem->product;
            $unitLimit = $product?->limitPriceForUnit($lockedItem->unit);
            if ($unitLimit !== null && $netUnitPrice + 0.01 < $unitLimit) {
                $maxPct = $product->maxDiscountPercentForUnit($lockedItem->unit, $unitPrice);
                $limitFmt = 'Rp ' . number_format($unitLimit, 0, ',', '.');
                $unitLabel = strtoupper($lockedItem->unit);
                $netFmt = 'Rp ' . number_format($netUnitPrice, 0, ',', '.');
                $maxText = $maxPct !== null ? ' (maksimal ' . $maxPct . '%)' : '';

                return [
                    'type' => 'error',
                    'message' => 'Diskon ditolak: harga bersih ' . $netFmt . '/' . $unitLabel
                        . ' di bawah batas harga minimum ' . $limitFmt . '/' . $unitLabel . $maxText . '.',
                ];
            }

            $oldOrderTotal = (float) $lockedOrder->total_amount;
            $oldDiscountAmount = (float) $lockedItem->discount_amount;
            $oldSubtotal = (float) $lockedItem->subtotal;

            $otherSubtotal = (float) OrderItem::where('order_id', $lockedOrder->id)
                ->where('id', '!=', $lockedItem->id)
                ->sum('subtotal');
            $newGrandTotal = round($otherSubtotal + $newSubtotal, 2);

            $approvedDeduction = $lockedOrder->approvedReturnDeduction();
            if ($newGrandTotal + 0.01 < $approvedDeduction) {
                return [
                    'type' => 'error',
                    'message' => 'Diskon ditolak: total nota baru (Rp ' . number_format($newGrandTotal, 0, ',', '.')
                        . ') lebih kecil dari potongan retur disetujui (Rp ' . number_format($approvedDeduction, 0, ',', '.') . ').',
                ];
            }

            $newNetTotal = max(0.0, round($newGrandTotal - $approvedDeduction, 2));

            $lockedItem->update([
                'discount_percentage' => $newPct,
                'discount_amount' => $newDiscountAmount,
                'subtotal' => $newSubtotal,
            ]);

            $lockedOrder->update(['total_amount' => $newGrandTotal]);

            // Pertahankan paid_amount aktual agar kelebihan bayar tidak hilang tertimpa!
            $payment = \App\Models\Payment::where('order_id', $lockedOrder->id)->lockForUpdate()->first();
            $overpaymentAmount = 0.0;
            if ($payment) {
                $rawPaid = (float) ($payment->paid_amount ?? 0);
                if ($rawPaid > $newNetTotal + 0.01) {
                    $overpaymentAmount = round($rawPaid - $newNetTotal, 2);
                    if ($payment->payment_status !== 'paid') {
                        $payment->update(['payment_status' => 'paid']);
                    }
                } elseif ($newNetTotal <= 0.01 || ($rawPaid + 0.01 >= $newNetTotal && $payment->payment_status !== 'paid')) {
                    $payment->update(['payment_status' => 'paid']);
                }
            }

            $reason = trim((string) ($validated['reason'] ?? ''));
            OrderDiscountLog::create([
                'order_id' => $lockedOrder->id,
                'order_item_id' => $lockedItem->id,
                'user_id' => auth()->id(),
                'old_discount_percentage' => $oldPct,
                'new_discount_percentage' => $newPct,
                'old_discount_amount' => $oldDiscountAmount,
                'new_discount_amount' => $newDiscountAmount,
                'old_subtotal' => $oldSubtotal,
                'new_subtotal' => $newSubtotal,
                'old_order_total' => $oldOrderTotal,
                'new_order_total' => $newGrandTotal,
                'unit_price' => $unitPrice,
                'limit_price' => $unitLimit,
                'overpayment_amount' => $overpaymentAmount,
                'reason' => $reason !== '' ? $reason : null,
            ]);

            $actorName = auth()->user()?->name ?? 'Admin';
            $itemName = $product?->product_name ?? 'Produk';
            $logLine = 'Diskon ' . $itemName . ' diubah ' . $oldPct . '% -> ' . $newPct . '% oleh ' . $actorName
                . ' pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                . ' (Total Rp ' . number_format($oldOrderTotal, 0, ',', '.')
                . ' -> Rp ' . number_format($newGrandTotal, 0, ',', '.') . ')';
            if ($overpaymentAmount > 0.01) {
                $logLine .= ' - KELEBIHAN BAYAR Rp ' . number_format($overpaymentAmount, 0, ',', '.') . ' perlu dikembalikan/kredit toko';
            }
            if ($reason !== '') {
                $logLine .= ' - Alasan: ' . $reason;
            }
            $existingNotes = trim((string) ($lockedOrder->notes ?? ''));
            $lockedOrder->update([
                'notes' => $existingNotes !== '' ? $existingNotes . "\n" . $logLine : $logLine,
            ]);

            if ($overpaymentAmount > 0.01) {
                return [
                    'type' => 'warning',
                    'message' => 'Diskon diterapkan. Perhatian: terdapat kelebihan bayar Rp '
                        . number_format($overpaymentAmount, 0, ',', '.')
                        . ' (nominal pembayaran asli tetap tersimpan untuk rekonsiliasi/refund).',
                ];
            }

            return [
                'type' => 'success',
                'message' => 'Diskon item berhasil diterapkan dan dicatat dalam riwayat audit.',
            ];
        });

        return back()->with($result['type'], $result['message']);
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

            PaymentSettlement::create([
                'order_id' => $lockedOrder->id,
                'payment_id' => $payment->id,
                'user_id' => auth()->id() ?? $lockedOrder->user_id,
                'amount' => round($payNow, 2),
                'method' => $validated['settlement_method'],
                'status' => 'approved',
                'note' => trim((string) ($validated['settlement_note'] ?? '')) ?: null,
                'verified_by' => auth()->id(),
                'verified_at' => now(),
            ]);

            $methodLabel = strtoupper($validated['settlement_method']);
            $noteText = trim((string) ($validated['settlement_note'] ?? ''));
            $payFmt = 'Rp ' . number_format($payNow, 0, ',', '.');
            $remFmt = 'Rp ' . number_format($newRemaining, 0, ',', '.');

            $log = $isFullyPaid
                ? 'Diverifikasi Lunas oleh Admin ' . $payFmt . ' (' . $methodLabel . ') pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                : 'Dicatat Cicilan oleh Admin ' . $payFmt . ' (' . $methodLabel . ') pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB · Sisa: ' . $remFmt;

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

    public function verifySettlement(Request $request, Order $order, PaymentSettlement $settlement)
    {
        if ((int) $settlement->order_id !== (int) $order->id) {
            abort(404);
        }

        $validated = $request->validate([
            'admin_note' => 'nullable|string|max:500',
        ]);

        $errorMsg = DB::transaction(function () use ($order, $settlement, $validated) {
            $lockedSettlement = PaymentSettlement::lockForUpdate()->findOrFail($settlement->id);
            if ($lockedSettlement->status !== 'pending') {
                return 'Pengajuan setoran ini sudah diproses sebelumnya.';
            }

            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);
            $payment = \App\Models\Payment::where('order_id', $lockedOrder->id)->lockForUpdate()->first();
            if (!$payment) {
                return 'Data pembayaran pesanan tidak ditemukan.';
            }
            if ($lockedOrder->order_status === 'cancelled') {
                return 'Tidak dapat memverifikasi setoran pada pesanan yang dibatalkan.';
            }
            if ($payment->payment_status === 'paid') {
                return 'Tagihan pesanan ini sudah berstatus lunas.';
            }

            $lockedOrder->setRelation('payment', $payment);
            $netTotal = $lockedOrder->netAmount();
            $alreadyPaid = $lockedOrder->effectivePaidAmount();
            $currentRemaining = $lockedOrder->remainingAmount();
            $payNow = (float) $lockedSettlement->amount;

            if ($payNow > $currentRemaining + 0.01) {
                return 'Nominal setoran (Rp ' . number_format($payNow, 0, ',', '.') . ') melebihi sisa tagihan saat ini (Rp ' . number_format($currentRemaining, 0, ',', '.') . ').';
            }

            $newPaid = min($netTotal, $alreadyPaid + $payNow);
            $newRemaining = max(0.0, $netTotal - $newPaid);
            $isFullyPaid = $newRemaining <= 0.01;

            $paymentUpdate = [
                'paid_amount' => $isFullyPaid ? $netTotal : $newPaid,
                'payment_status' => $isFullyPaid ? 'paid' : $payment->payment_status,
            ];
            if ($lockedSettlement->proof_url && empty($payment->proof_of_transfer_url)) {
                $paymentUpdate['proof_of_transfer_url'] = $lockedSettlement->proof_url;
            }
            $payment->update($paymentUpdate);

            $adminNote = trim((string) ($validated['admin_note'] ?? ''));
            $lockedSettlement->update([
                'status' => 'approved',
                'verified_by' => auth()->id(),
                'verified_at' => now(),
                'admin_note' => $adminNote !== '' ? $adminNote : null,
            ]);

            $payFmt = 'Rp ' . number_format($payNow, 0, ',', '.');
            $remFmt = 'Rp ' . number_format($newRemaining, 0, ',', '.');
            $methodLabel = strtoupper($lockedSettlement->method);
            $log = $isFullyPaid
                ? 'Setoran ' . $payFmt . ' (' . $methodLabel . ') diverifikasi Lunas oleh Admin pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                : 'Setoran cicilan ' . $payFmt . ' (' . $methodLabel . ') diverifikasi Admin pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB · Sisa: ' . $remFmt;
            if ($adminNote !== '') {
                $log .= ' - ' . $adminNote;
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

        return back()->with('success', 'Setoran pada pesanan #' . $order->order_number . ' berhasil diverifikasi.');
    }

    public function rejectSettlement(Request $request, Order $order, PaymentSettlement $settlement)
    {
        if ((int) $settlement->order_id !== (int) $order->id) {
            abort(404);
        }

        $validated = $request->validate([
            'admin_note' => 'required|string|max:500',
        ], [
            'admin_note.required' => 'Alasan penolakan wajib diisi agar sales mengetahui penyebabnya.',
        ]);

        $errorMsg = DB::transaction(function () use ($order, $settlement, $validated) {
            $lockedSettlement = PaymentSettlement::lockForUpdate()->findOrFail($settlement->id);
            if ($lockedSettlement->status !== 'pending') {
                return 'Pengajuan setoran ini sudah diproses sebelumnya.';
            }

            $reason = trim($validated['admin_note']);
            $lockedSettlement->update([
                'status' => 'rejected',
                'verified_by' => auth()->id(),
                'verified_at' => now(),
                'admin_note' => $reason,
            ]);

            $payFmt = 'Rp ' . number_format((float) $lockedSettlement->amount, 0, ',', '.');
            $log = 'Setoran ' . $payFmt . ' (' . strtoupper($lockedSettlement->method) . ') DITOLAK Admin pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB - Alasan: ' . $reason;
            $existing = trim((string) ($order->notes ?? ''));
            $order->update([
                'notes' => $existing !== '' ? $existing . "\n" . $log : $log,
            ]);

            return null;
        });

        if ($errorMsg !== null) {
            return back()->with('error', $errorMsg);
        }

        return back()->with('success', 'Pengajuan setoran pada pesanan #' . $order->order_number . ' telah ditolak.');
    }
}
