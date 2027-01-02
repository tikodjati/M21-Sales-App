<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentSettlement;
use App\Models\Product;
use App\Models\Store;
use App\Models\Visit;
use App\Services\MediaStorageService;
use App\Services\SalesTimelineService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    /**
     * Riwayat pesanan (Sales melihat order miliknya, Admin melihat seluruh order)
     */
    public function index(Request $request)
    {
        $currentUser = $request->user();

        $query = Order::with(['store:id,store_name', 'user:id,name', 'items.product', 'payment', 'returns.items', 'settlements'])
            ->latest();

        if ($currentUser->isSales()) {
            $query->where('user_id', $currentUser->id);
        }

        $orders = $query->get()->map(function ($order) {
            $payment = $order->payment;
            $isOverdue = $order->isOverdue();

            $totalAmount = (float) $order->total_amount;
            $approvedReturnAmount = $order->approvedReturnTotal();
            $approvedReturnDeduction = $order->approvedReturnDeduction();
            $approvedFinancialReturnTotal = $order->approvedFinancialReturnTotal();
            $poValue = max(0.0, round($totalAmount - $approvedFinancialReturnTotal, 2));
            $netAmount = $order->netAmount();
            $paidAmount = $order->effectivePaidAmount();
            $remainingAmount = $order->remainingAmount();
            $pendingReturnCount = $order->pendingReturnCount();
            $pendingSettlementCount = $order->pendingSettlementCount();
            $pendingSettlementAmount = $order->pendingSettlementAmount();

            return [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'user_id' => $order->user_id,
                'sales_name' => $order->user?->name ?? 'Sales',
                'store_id' => $order->store_id,
                'store_name' => $order->store?->store_name ?? 'Toko',
                'visit_id' => $order->visit_id,
                'total_amount' => $totalAmount,
                'approved_return_amount' => $approvedReturnAmount,
                'approved_return_deduction' => $approvedReturnDeduction,
                'approved_financial_return_total' => $approvedFinancialReturnTotal,
                'po_value' => $poValue,
                'net_amount' => $netAmount,
                'pending_return_count' => $pendingReturnCount,
                'pending_settlement_count' => $pendingSettlementCount,
                'pending_settlement_amount' => $pendingSettlementAmount,
                'order_status' => $order->order_status,
                'notes' => $order->notes,
                'created_at' => $order->created_at,
                'payment' => $payment ? [
                    'id' => $payment->id,
                    'order_id' => $payment->order_id,
                    'payment_method' => $payment->payment_method,
                    'payment_status' => $isOverdue ? 'overdue' : $payment->payment_status,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => $remainingAmount,
                    'due_date' => $payment->due_date?->format('Y-m-d'),
                    'bank_account_destination' => $payment->bank_account_destination,
                    'proof_of_transfer_url' => app(MediaStorageService::class)->resolveUrl($payment->proof_of_transfer_url),
                    'is_overdue' => $isOverdue,
                ] : null,
                'items' => $order->items->map(function ($item) use ($order) {
                    $returnedQty = $order->returnedQuantityForItem($item->id);
                    $returnableQty = max(0, (int) $item->quantity - $returnedQty);

                    return [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product?->product_name ?? 'Produk',
                        'unit' => $item->unit,
                        'quantity' => $item->quantity,
                        'returned_quantity' => $returnedQty,
                        'returnable_quantity' => $returnableQty,
                        'unit_price' => (float) $item->unit_price,
                        'is_discount_requested' => (bool) $item->is_discount_requested,
                        'discount_percentage' => (float) $item->discount_percentage,
                        'discount_amount' => (float) $item->discount_amount,
                        'subtotal' => (float) $item->subtotal,
                    ];
                }),
            ];
        });

        return response()->json([
            'data' => $orders,
        ]);
    }

    /**
     * Submit pesanan baru oleh Sales (BR-05: Auto-approved)
     */
    public function store(Request $request)
    {
        $currentUser = $request->user();

        // 1. Normalisasi jika items dikirim dalam bentuk JSON string (misal dari multipart/form-data)
        if (is_string($request->items)) {
            $decoded = json_decode($request->items, true);
            if (is_array($decoded)) {
                $request->merge(['items' => $decoded]);
            }
        }

        // 2. Normalisasi boolean is_discount_requested dan visit_id
        if (is_array($request->items)) {
            $items = $request->items;
            foreach ($items as $k => $item) {
                if (isset($item['is_discount_requested'])) {
                    $items[$k]['is_discount_requested'] = filter_var($item['is_discount_requested'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
                }
            }
            $request->merge(['items' => $items]);
        }

        if (empty($request->visit_id)) {
            $request->merge(['visit_id' => null]);
        }

        $request->validate([
            'store_id' => 'required|exists:stores,id',
            'visit_id' => 'nullable|exists:visits,id',
            'payment_method' => 'required|in:cash,tempo,transfer',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.unit' => 'required|in:pack,box',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.is_discount_requested' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
            'proof_of_transfer' => 'nullable|image|max:5120',
        ]);

        $store = Store::findOrFail($request->store_id);

        // BR-01: Verifikasi toko milik sales
        if ((int) $store->user_id !== (int) $currentUser->id && !$currentUser->isAdmin()) {
            return response()->json([
                'message' => 'Anda tidak memiliki wewenang membuat pesanan pada toko milik sales lain.',
            ], 403);
        }

        // Verifikasi visit_id (jika dikirim) benar-benar milik sales dan toko yang sama
        if (!empty($request->visit_id)) {
            $visit = Visit::findOrFail($request->visit_id);
            if ((int) $visit->store_id !== (int) $store->id) {
                return response()->json([
                    'message' => 'Sesi check-in kunjungan tidak sesuai dengan toko yang dipilih.',
                ], 422);
            }
            if ((int) $visit->user_id !== (int) $currentUser->id && !$currentUser->isAdmin()) {
                return response()->json([
                    'message' => 'Anda tidak memiliki wewenang menggunakan sesi kunjungan milik sales lain.',
                ], 403);
            }
        }

        // Jika transfer, wajib ada bukti transfer
        if ($request->payment_method === 'transfer' && !$request->hasFile('proof_of_transfer')) {
            return response()->json([
                'message' => 'Pembayaran via transfer bank BRI wajib melampirkan foto struk bukti transfer.',
            ], 422);
        }

        return DB::transaction(function () use ($request, $currentUser, $store) {
            $orderNumber = 'M21-' . date('Ymd') . '-' . strtoupper(Str::random(5));
            $grandTotal = 0;
            $itemsData = [];

            foreach ($request->items as $item) {
                $product = Product::findOrFail($item['product_id']);
                if (!$product->is_active) {
                    return response()->json([
                        'message' => 'Produk "' . $product->product_name . '" sedang nonaktif dan tidak dapat dipesan.',
                    ], 422);
                }
                $unit = strtolower($item['unit']);
                $quantity = (int) $item['quantity'];

                $unitPrice = match ($unit) {
                    'box' => (float) $product->price_box,
                    default => (float) $product->price_pack,
                };

                if ($unitPrice <= 0) {
                    return response()->json([
                        'message' => 'Satuan ' . strtoupper($unit) . ' tidak tersedia untuk produk "' . $product->product_name . '".',
                    ], 422);
                }

                $isDiscountRequested = filter_var($item['is_discount_requested'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $discountPercentage = 0.0;
                $discountAmount = 0.0;
                $subtotal = $unitPrice * $quantity;

                $grandTotal += $subtotal;

                $itemsData[] = [
                    'product_id' => $product->id,
                    'unit' => $unit,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'is_discount_requested' => $isDiscountRequested,
                    'discount_percentage' => $discountPercentage,
                    'discount_amount' => $discountAmount,
                    'subtotal' => $subtotal,
                ];
            }

            $trimmedNotes = trim((string) ($request->notes ?? ''));

            // Peringatan tagihan overdue bila membuat pesanan tempo baru
            $overdueCount = 0;
            $overdueTotal = 0.0;
            $warningMessage = null;
            if ($request->payment_method === 'tempo') {
                $overdueOrders = Order::with(['payment', 'returns'])
                    ->where('store_id', $store->id)
                    ->where('order_status', '!=', 'cancelled')
                    ->get()
                    ->filter(fn (Order $o) => $o->isOverdue());
                $overdueCount = $overdueOrders->count();
                $overdueTotal = round((float) $overdueOrders->sum(fn (Order $o) => $o->remainingAmount()), 2);

                if ($overdueCount > 0 && $overdueTotal > 0.01) {
                    $warningMessage = 'Perhatian: toko masih memiliki ' . $overdueCount
                        . ' tagihan overdue senilai Rp ' . number_format($overdueTotal, 0, ',', '.') . '.';
                    $warnLine = 'PERINGATAN OVERDUE: Pesanan tempo dibuat saat toko memiliki '
                        . $overdueCount . ' tagihan overdue (Rp ' . number_format($overdueTotal, 0, ',', '.') . ').';
                    $trimmedNotes = $trimmedNotes !== '' ? $trimmedNotes . "\n" . $warnLine : $warnLine;
                }
            }

            // 1. Buat Order (Auto-approved)
            $order = Order::create([
                'order_number' => $orderNumber,
                'user_id' => $currentUser->id,
                'store_id' => $store->id,
                'visit_id' => $request->visit_id,
                'total_amount' => $grandTotal,
                'order_status' => 'approved',
                'notes' => $trimmedNotes !== '' ? $trimmedNotes : null,
            ]);

            // 2. Simpan Order Items
            foreach ($itemsData as $data) {
                $order->items()->create($data);
            }

            // 3. Simpan Payment
            $dueDate = null;
            $paymentStatus = 'pending';

            if ($request->payment_method === 'tempo') {
                $dueDate = now('Asia/Jakarta')->addDays(14)->toDateString(); // Jatuh tempo 14 hari (WIB)
            } elseif ($request->payment_method === 'cash') {
                $paymentStatus = 'paid';
            }

            $proofPath = null;
            if ($request->hasFile('proof_of_transfer')) {
                $proofPath = $this->storeProofImage($request->file('proof_of_transfer'));
            }

            Payment::create([
                'order_id' => $order->id,
                'payment_method' => $request->payment_method,
                'payment_status' => $paymentStatus,
                'paid_amount' => $paymentStatus === 'paid' ? $grandTotal : 0,
                'due_date' => $dueDate,
                'bank_account_destination' => 'BRI 300601003045505',
                'proof_of_transfer_url' => $proofPath,
            ]);

            $methodLabel = strtoupper((string) $request->payment_method);
            app(SalesTimelineService::class)->recordEvent(
                user: $currentUser,
                eventType: 'order',
                title: 'Pesanan #' . $order->order_number,
                description: $store->store_name . ' - Metode ' . $methodLabel . ($trimmedNotes !== '' ? ' - Catatan: ' . $trimmedNotes : ''),
                storeId: $store->id,
                amount: (float) $grandTotal,
                latitude: $store->latitude !== null ? (float) $store->latitude : null,
                longitude: $store->longitude !== null ? (float) $store->longitude : null,
                meta: [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'payment_method' => $request->payment_method,
                    'has_overdue_warning' => $overdueCount > 0,
                ],
            );

            $responsePayload = [
                'message' => 'Pesanan berhasil dibuat dan otomatis disetujui (Auto-approved).',
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'total_amount' => $order->total_amount,
                'has_overdue_warning' => $overdueCount > 0,
            ];
            if ($warningMessage !== null) {
                $responsePayload['overdue_count'] = $overdueCount;
                $responsePayload['overdue_amount'] = $overdueTotal;
                $responsePayload['warning_message'] = $warningMessage;
            }

            return response()->json($responsePayload, 201);
        });
    }

    /**
     * Membatalkan pesanan oleh Sales (BR-06)
     */
    public function cancel($id, Request $request)
    {
        $currentUser = $request->user();

        return DB::transaction(function () use ($id, $currentUser) {
            $order = Order::lockForUpdate()->findOrFail($id);
            $payment = Payment::where('order_id', $order->id)->lockForUpdate()->first();

            if ((int) $order->user_id !== (int) $currentUser->id && !$currentUser->isAdmin()) {
                return response()->json([
                    'message' => 'Anda tidak memiliki hak untuk membatalkan pesanan ini.',
                ], 403);
            }

            if ($order->order_status === 'cancelled') {
                return response()->json([
                    'message' => 'Pesanan #' . $order->order_number . ' sudah dibatalkan sebelumnya.',
                ], 422);
            }

            if ($payment && ($payment->payment_status === 'paid' || (float) ($payment->paid_amount ?? 0) > 0)) {
                return response()->json([
                    'message' => 'Pesanan yang sudah dibayar atau dicicil tidak dapat dibatalkan.',
                ], 422);
            }

            if ($order->hasActiveReturns()) {
                return response()->json([
                    'message' => 'Pesanan yang memiliki pengajuan atau riwayat retur tidak dapat dibatalkan.',
                ], 422);
            }

            if ($order->pendingSettlementCount() > 0) {
                return response()->json([
                    'message' => 'Pesanan yang memiliki pengajuan setoran menunggu verifikasi Admin tidak dapat dibatalkan.',
                ], 422);
            }

            $order->update([
                'order_status' => 'cancelled',
            ]);

            return response()->json([
                'message' => 'Pesanan #' . $order->order_number . ' berhasil dibatalkan.',
            ]);
        });
    }

    /**
     * Menandai tagihan pesanan (overdue/tempo) menjadi lunas setelah penagihan Sales
     */
    public function markAsPaid($id, Request $request)
    {
        $currentUser = $request->user();
        $order = Order::with('payment')->findOrFail($id);

        if ((int) $order->user_id !== (int) $currentUser->id && !$currentUser->isAdmin()) {
            return response()->json([
                'message' => 'Anda tidak memiliki hak untuk memproses pelunasan tagihan ini.',
            ], 403);
        }

        if ($order->order_status === 'cancelled') {
            return response()->json([
                'message' => 'Pesanan yang sudah dibatalkan tidak dapat ditandai lunas.',
            ], 422);
        }

        $payment = $order->payment;
        if (!$payment) {
            return response()->json([
                'message' => 'Data pembayaran untuk pesanan ini tidak ditemukan.',
            ], 422);
        }

        if ($payment->payment_status === 'paid') {
            return response()->json([
                'message' => 'Tagihan #' . $order->order_number . ' sudah berstatus lunas.',
            ], 422);
        }

        $validated = $request->validate([
            'paid_amount' => 'nullable|numeric|min:1',
            'settlement_method' => 'nullable|in:cash,transfer',
            'settlement_note' => 'nullable|string|max:255',
            'proof_of_transfer' => 'nullable|image|max:5120',
        ]);

        $method = $validated['settlement_method'] ?? 'cash';
        if ($method === 'transfer' && !$request->hasFile('proof_of_transfer') && !$currentUser->isAdmin()) {
            return response()->json([
                'message' => 'Pembayaran via Transfer BRI wajib melampirkan foto bukti transfer.',
            ], 422);
        }

        return DB::transaction(function () use ($id, $currentUser, $request, $validated, $method) {
            $order = Order::lockForUpdate()->findOrFail($id);
            $payment = Payment::where('order_id', $order->id)->lockForUpdate()->first();

            if (!$payment) {
                return response()->json([
                    'message' => 'Data pembayaran untuk pesanan ini tidak ditemukan.',
                ], 422);
            }

            if ($order->order_status === 'cancelled') {
                return response()->json([
                    'message' => 'Pesanan yang sudah dibatalkan tidak dapat ditandai lunas.',
                ], 422);
            }

            if ($payment->payment_status === 'paid') {
                return response()->json([
                    'message' => 'Tagihan #' . $order->order_number . ' sudah berstatus lunas.',
                ], 422);
            }

            $order->setRelation('payment', $payment);
            $netAmount = $order->netAmount();
            $alreadyPaid = $order->effectivePaidAmount();
            $currentRemaining = $order->remainingAmount();

            if ($currentRemaining <= 0.01) {
                return response()->json([
                    'message' => 'Tagihan #' . $order->order_number . ' sudah tidak memiliki sisa pembayaran.',
                ], 422);
            }

            $pendingAmount = (float) PaymentSettlement::where('order_id', $order->id)
                ->where('status', 'pending')
                ->sum('amount');
            $availableToClaim = max(0.0, round($currentRemaining - $pendingAmount, 2));

            if (!$currentUser->isAdmin() && $availableToClaim <= 0.01) {
                return response()->json([
                    'message' => 'Tagihan #' . $order->order_number . ' sudah memiliki pengajuan setoran penuh yang menunggu verifikasi Admin.',
                ], 422);
            }

            $payNow = isset($validated['paid_amount'])
                ? (float) $validated['paid_amount']
                : ($currentUser->isAdmin() ? $currentRemaining : $availableToClaim);

            $maxAllowed = $currentUser->isAdmin() ? $currentRemaining : $availableToClaim;
            if ($payNow > $maxAllowed + 0.01) {
                return response()->json([
                    'message' => $pendingAmount > 0.01 && !$currentUser->isAdmin()
                        ? 'Nominal melebihi sisa tagihan yang belum diajukan (Rp ' . number_format($maxAllowed, 0, ',', '.') . '; Rp ' . number_format($pendingAmount, 0, ',', '.') . ' sedang menunggu verifikasi Admin).'
                        : 'Nominal pembayaran melebihi sisa tagihan (Rp ' . number_format($currentRemaining, 0, ',', '.') . ').',
                ], 422);
            }

            $proofPath = $request->hasFile('proof_of_transfer')
                ? $this->storeProofImage($request->file('proof_of_transfer'))
                : null;

            $methodLabel = strtoupper($method);
            $noteText = trim((string) ($validated['settlement_note'] ?? ''));
            $payNowFmt = 'Rp ' . number_format($payNow, 0, ',', '.');
            $store = $order->store;

            // Sales WAJIB melalui verifikasi Admin (tidak bisa langsung mengubah piutang menjadi lunas sendiri).
            if (!$currentUser->isAdmin()) {
                $settlement = PaymentSettlement::create([
                    'order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'user_id' => $currentUser->id,
                    'amount' => round($payNow, 2),
                    'method' => $method,
                    'status' => 'pending',
                    'proof_url' => $proofPath,
                    'note' => $noteText !== '' ? $noteText : null,
                ]);

                $logLine = 'Pengajuan setoran ' . $payNowFmt . ' (' . $methodLabel . ') oleh ' . $currentUser->name
                    . ' pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB - Menunggu verifikasi Admin'
                    . ($noteText !== '' ? ' - ' . $noteText : '');
                $existingNotes = trim((string) ($order->notes ?? ''));
                $order->update([
                    'notes' => $existingNotes !== '' ? $existingNotes . "\n" . $logLine : $logLine,
                ]);

                app(SalesTimelineService::class)->recordEvent(
                    user: $currentUser,
                    eventType: 'payment',
                    title: 'Ajukan Setoran #' . $order->order_number,
                    description: ($store?->store_name ?? 'Toko') . ' - ' . $methodLabel . ' (menunggu verifikasi Admin)' . ($noteText !== '' ? ' - ' . $noteText : ''),
                    storeId: $order->store_id,
                    amount: (float) $payNow,
                    latitude: $store?->latitude !== null ? (float) $store->latitude : null,
                    longitude: $store?->longitude !== null ? (float) $store->longitude : null,
                    meta: ['order_id' => $order->id, 'settlement_id' => $settlement->id, 'status' => 'pending', 'settlement_method' => $method],
                );

                return response()->json([
                    'message' => 'Setoran ' . $payNowFmt . ' (' . $methodLabel . ') berhasil diajukan dan menunggu verifikasi Admin.',
                    'status' => 'pending',
                    'is_fully_paid' => false,
                    'paid_amount' => $alreadyPaid,
                    'remaining_amount' => $currentRemaining,
                    'pending_settlement_id' => $settlement->id,
                    'pending_settlement_amount' => round($pendingAmount + $payNow, 2),
                    'pending_settlement_count' => PaymentSettlement::where('order_id', $order->id)->where('status', 'pending')->count(),
                ], 201);
            }

            // Admin dapat memverifikasi langsung & tetap tercatat di payment_settlements sebagai audit log.
            $newPaid = min($netAmount, $alreadyPaid + $payNow);
            $newRemaining = max(0.0, $netAmount - $newPaid);
            $isNowFullyPaid = $newRemaining <= 0.01;

            $updatePayment = [
                'paid_amount' => $isNowFullyPaid ? $netAmount : $newPaid,
                'payment_status' => $isNowFullyPaid ? 'paid' : $payment->payment_status,
            ];
            if ($proofPath !== null) {
                $updatePayment['proof_of_transfer_url'] = $proofPath;
            }
            $payment->update($updatePayment);

            PaymentSettlement::create([
                'order_id' => $order->id,
                'payment_id' => $payment->id,
                'user_id' => $currentUser->id,
                'amount' => round($payNow, 2),
                'method' => $method,
                'status' => 'approved',
                'proof_url' => $proofPath,
                'note' => $noteText !== '' ? $noteText : null,
                'verified_by' => $currentUser->id,
                'verified_at' => now(),
            ]);

            $remainingFmt = 'Rp ' . number_format($newRemaining, 0, ',', '.');
            if ($isNowFullyPaid) {
                $settlementLog = 'Dilunasi ' . $payNowFmt . ' (' . $methodLabel . ') pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                    . ($noteText !== '' ? ' - ' . $noteText : '');
            } else {
                $settlementLog = 'Cicilan ' . $payNowFmt . ' (' . $methodLabel . ') pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                    . ' · Sisa: ' . $remainingFmt
                    . ($noteText !== '' ? ' - ' . $noteText : '');
            }

            $existingNotes = trim((string) ($order->notes ?? ''));
            $order->update([
                'notes' => $existingNotes !== '' ? $existingNotes . "\n" . $settlementLog : $settlementLog,
            ]);

            $responseMessage = $isNowFullyPaid
                ? 'Tagihan #' . $order->order_number . ' berhasil dilunasi.'
                : 'Cicilan ' . $payNowFmt . ' dicatat. Sisa tagihan: ' . $remainingFmt . '.';

            app(SalesTimelineService::class)->recordEvent(
                user: $currentUser,
                eventType: 'payment',
                title: ($isNowFullyPaid ? 'Pelunasan #' : 'Cicilan #') . $order->order_number,
                description: ($store?->store_name ?? 'Toko') . ' - ' . $methodLabel . ($noteText !== '' ? ' - ' . $noteText : ''),
                storeId: $order->store_id,
                amount: (float) $payNow,
                latitude: $store?->latitude !== null ? (float) $store->latitude : null,
                longitude: $store?->longitude !== null ? (float) $store->longitude : null,
                meta: ['order_id' => $order->id, 'is_fully_paid' => $isNowFullyPaid, 'settlement_method' => $method],
            );

            return response()->json([
                'message' => $responseMessage,
                'status' => 'approved',
                'is_fully_paid' => $isNowFullyPaid,
                'paid_amount' => $isNowFullyPaid ? $netAmount : $newPaid,
                'remaining_amount' => $isNowFullyPaid ? 0.0 : $newRemaining,
            ], 200);
        });
    }

    private function storeProofImage($uploadedFile): string
    {
        return app(MediaStorageService::class)->storeUploadedFile($uploadedFile, 'proofs');
    }
}
