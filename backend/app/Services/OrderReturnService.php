<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderReturnService
{
    /**
     * Membuat pengajuan retur baru (kiriman atau tagihan) secara atomik dengan row lock.
     *
     * @param  array{
     *     return_type: string,
     *     resolution: string,
     *     reason: string,
     *     notes?: ?string,
     *     admin_note?: ?string,
     *     adjustment_amount?: float|int|null,
     *     items?: array<int, array{order_item_id: int, quantity: int, item_condition?: string}>
     * }  $payload
     */
    public function createReturn(
        Order $order,
        User $actor,
        array $payload,
        ?UploadedFile $photo = null,
        bool $autoApprove = false
    ): OrderReturn {
        return DB::transaction(function () use ($order, $actor, $payload, $photo, $autoApprove) {
            $lockedOrder = Order::with(['items.product', 'payment'])->lockForUpdate()->findOrFail($order->id);
            $payment = Payment::where('order_id', $lockedOrder->id)->lockForUpdate()->first();
            if ($payment) {
                $lockedOrder->setRelation('payment', $payment);
            }

            if ($lockedOrder->order_status === 'cancelled') {
                throw ValidationException::withMessages([
                    'order_id' => 'Pesanan yang sudah dibatalkan tidak dapat diajukan retur.',
                ]);
            }

            $returnType = (string) ($payload['return_type'] ?? 'delivery');
            $resolution = (string) ($payload['resolution'] ?? 'deduct_bill');
            $reason = trim((string) ($payload['reason'] ?? ''));
            $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : null;
            $adminNote = isset($payload['admin_note']) ? trim((string) $payload['admin_note']) : null;
            $rawItems = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            $adjustmentAmount = round((float) ($payload['adjustment_amount'] ?? 0), 2);

            if (!array_key_exists($returnType, OrderReturn::TYPES)) {
                throw ValidationException::withMessages([
                    'return_type' => 'Jenis retur tidak valid.',
                ]);
            }

            if (!array_key_exists($resolution, OrderReturn::RESOLUTIONS)) {
                throw ValidationException::withMessages([
                    'resolution' => 'Metode penyelesaian retur tidak valid.',
                ]);
            }

            if ($reason === '') {
                throw ValidationException::withMessages([
                    'reason' => 'Alasan retur wajib diisi.',
                ]);
            }

            $orderItemsById = $lockedOrder->items->keyBy('id');
            $preparedItems = [];
            $seenOrderItemIds = [];
            $totalReturnAmount = 0.0;

            foreach ($rawItems as $idx => $itemInput) {
                $qty = (int) ($itemInput['quantity'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $orderItemId = (int) ($itemInput['order_item_id'] ?? 0);
                if (isset($seenOrderItemIds[$orderItemId])) {
                    throw ValidationException::withMessages([
                        'items' => 'Item yang sama tidak boleh diduplikasi dalam satu pengajuan retur.',
                    ]);
                }
                $seenOrderItemIds[$orderItemId] = true;

                $orderItem = $orderItemsById->get($orderItemId);
                if (!$orderItem) {
                    throw ValidationException::withMessages([
                        "items.$idx.order_item_id" => 'Item pesanan tidak ditemukan pada nota #' . $lockedOrder->order_number . '.',
                    ]);
                }

                $alreadyReturned = (int) OrderReturnItem::where('order_item_id', $orderItem->id)
                    ->whereHas('orderReturn', fn ($q) => $q->whereIn('status', ['pending', 'approved']))
                    ->sum('quantity');

                $returnable = max(0, (int) $orderItem->quantity - $alreadyReturned);
                if ($qty > $returnable) {
                    $productName = $orderItem->product?->product_name ?? 'Produk';
                    throw ValidationException::withMessages([
                        'items' => "Jumlah retur {$productName} ({$qty} " . strtoupper($orderItem->unit) . ") melebihi sisa yang dapat diretur ({$returnable} " . strtoupper($orderItem->unit) . ').',
                    ]);
                }

                $condition = (string) ($itemInput['item_condition'] ?? 'damaged');
                if (!array_key_exists($condition, OrderReturn::CONDITIONS)) {
                    $condition = 'damaged';
                }

                $netUnitPrice = $orderItem->quantity > 0
                    ? round((float) $orderItem->subtotal / (int) $orderItem->quantity, 2)
                    : round((float) $orderItem->unit_price, 2);

                $subtotal = round($netUnitPrice * $qty, 2);
                $totalReturnAmount += $subtotal;

                $preparedItems[] = [
                    'order_item_id' => $orderItem->id,
                    'product_id' => $orderItem->product_id,
                    'unit' => $orderItem->unit,
                    'quantity' => $qty,
                    'unit_price' => $netUnitPrice,
                    'item_condition' => $condition,
                    'subtotal' => $subtotal,
                ];
            }

            if ($returnType === 'delivery' && empty($preparedItems)) {
                throw ValidationException::withMessages([
                    'items' => 'Retur kiriman wajib memilih minimal 1 item barang dengan jumlah retur lebih dari 0.',
                ]);
            }

            if ($returnType === 'billing' && empty($preparedItems)) {
                if ($adjustmentAmount <= 0) {
                    throw ValidationException::withMessages([
                        'adjustment_amount' => 'Retur tagihan wajib memilih item atau mengisi nominal penyesuaian tagihan.',
                    ]);
                }
                if ($adjustmentAmount > $lockedOrder->netAmount() + 0.01) {
                    throw ValidationException::withMessages([
                        'adjustment_amount' => 'Nominal penyesuaian melebihi total tagihan bersih nota (Rp ' . number_format($lockedOrder->netAmount(), 0, ',', '.') . ').',
                    ]);
                }
                $totalReturnAmount = $adjustmentAmount;
            }

            $totalReturnAmount = round($totalReturnAmount, 2);
            if ($totalReturnAmount <= 0) {
                throw ValidationException::withMessages([
                    'total_return_amount' => 'Nilai retur harus lebih besar dari Rp 0.',
                ]);
            }

            if ($resolution === 'deduct_bill') {
                $this->assertDeductBillAllowed($lockedOrder, $payment, $totalReturnAmount);
            } elseif (in_array($resolution, ['refund_cash', 'refund_transfer'], true)) {
                $this->assertRefundAllowed($lockedOrder, $payment, $totalReturnAmount);
            }

            $photoPath = $photo ? $this->storePhoto($photo) : null;
            $returnNumber = 'RET-' . date('Ymd') . '-' . strtoupper(Str::random(5));

            $orderReturn = OrderReturn::create([
                'return_number' => $returnNumber,
                'order_id' => $lockedOrder->id,
                'store_id' => $lockedOrder->store_id,
                'user_id' => $actor->id,
                'return_type' => $returnType,
                'resolution' => $resolution,
                'status' => $autoApprove ? 'approved' : 'pending',
                'total_return_amount' => $totalReturnAmount,
                'reason' => $reason,
                'notes' => $notes !== '' ? $notes : null,
                'admin_note' => $autoApprove && $adminNote !== '' ? $adminNote : null,
                'photo_url' => $photoPath,
                'approved_by' => $autoApprove ? $actor->id : null,
                'approved_at' => $autoApprove ? now() : null,
            ]);

            foreach ($preparedItems as $itemRow) {
                $orderReturn->items()->create($itemRow);
            }

            if ($autoApprove) {
                $this->syncOrderAfterApproval($lockedOrder, $payment, $orderReturn, $actor);
            }

            return $orderReturn->load(['order', 'store', 'user', 'approver', 'items.product']);
        });
    }

    /**
     * Menyetujui pengajuan retur yang berstatus pending.
     */
    public function approveReturn(OrderReturn $orderReturn, User $admin, ?string $adminNote = null): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $admin, $adminNote) {
            $lockedReturn = OrderReturn::lockForUpdate()->findOrFail($orderReturn->id);
            if ($lockedReturn->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Retur #' . $lockedReturn->return_number . ' sudah diproses sebelumnya.',
                ]);
            }

            $lockedOrder = Order::with('payment')->lockForUpdate()->findOrFail($lockedReturn->order_id);
            $payment = Payment::where('order_id', $lockedOrder->id)->lockForUpdate()->first();
            if ($payment) {
                $lockedOrder->setRelation('payment', $payment);
            }

            if ($lockedOrder->order_status === 'cancelled') {
                throw ValidationException::withMessages([
                    'status' => 'Tidak dapat menyetujui retur pada pesanan yang sudah dibatalkan.',
                ]);
            }

            if ($lockedReturn->resolution === 'deduct_bill') {
                $this->assertDeductBillAllowed(
                    $lockedOrder,
                    $payment,
                    (float) $lockedReturn->total_return_amount,
                    $lockedReturn->id
                );
            } elseif (in_array($lockedReturn->resolution, ['refund_cash', 'refund_transfer'], true)) {
                $this->assertRefundAllowed(
                    $lockedOrder,
                    $payment,
                    (float) $lockedReturn->total_return_amount,
                    $lockedReturn->id
                );
            }

            $cleanNote = $adminNote !== null ? trim($adminNote) : null;
            $lockedReturn->update([
                'status' => 'approved',
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'admin_note' => $cleanNote !== '' ? $cleanNote : $lockedReturn->admin_note,
            ]);

            $this->syncOrderAfterApproval($lockedOrder, $payment, $lockedReturn, $admin);

            return $lockedReturn->fresh(['order', 'store', 'user', 'approver', 'items.product']);
        });
    }

    /**
     * Menolak pengajuan retur yang berstatus pending (alasan penolakan wajib diisi).
     */
    public function rejectReturn(OrderReturn $orderReturn, User $admin, string $adminNote): OrderReturn
    {
        $cleanNote = trim($adminNote);
        if ($cleanNote === '') {
            throw ValidationException::withMessages([
                'admin_note' => 'Alasan penolakan wajib diisi agar sales mengetahui penyebabnya.',
            ]);
        }

        return DB::transaction(function () use ($orderReturn, $admin, $cleanNote) {
            $lockedReturn = OrderReturn::lockForUpdate()->findOrFail($orderReturn->id);
            if ($lockedReturn->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Retur #' . $lockedReturn->return_number . ' sudah diproses sebelumnya.',
                ]);
            }

            $lockedReturn->update([
                'status' => 'rejected',
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'admin_note' => $cleanNote,
            ]);

            return $lockedReturn->fresh(['order', 'store', 'user', 'approver', 'items.product']);
        });
    }

    private function assertDeductBillAllowed(
        Order $lockedOrder,
        ?Payment $payment,
        float $returnAmount,
        ?int $excludeReturnId = null
    ): void {
        if (!$payment || $payment->payment_status === 'paid') {
            throw ValidationException::withMessages([
                'resolution' => 'Tagihan pesanan ini sudah lunas sehingga tidak bisa Potong Tagihan. Pilih Tukar Barang, Refund Tunai, atau Refund Transfer.',
            ]);
        }

        $pendingDeductQuery = OrderReturn::where('order_id', $lockedOrder->id)
            ->where('status', 'pending')
            ->where('resolution', 'deduct_bill');

        if ($excludeReturnId !== null) {
            $pendingDeductQuery->where('id', '!=', $excludeReturnId);
        }

        $pendingDeduct = round((float) $pendingDeductQuery->sum('total_return_amount'), 2);
        $pendingSettlement = $lockedOrder->pendingSettlementAmount();
        $availableRemaining = max(0.0, round($lockedOrder->remainingAmount() - $pendingDeduct - $pendingSettlement, 2));

        if ($returnAmount > $availableRemaining + 0.01) {
            $detail = $pendingSettlement > 0.01
                ? ' (termasuk Rp ' . number_format($pendingSettlement, 0, ',', '.') . ' setoran menunggu verifikasi Admin)'
                : '';
            throw ValidationException::withMessages([
                'resolution' => 'Nominal retur Potong Tagihan (Rp ' . number_format($returnAmount, 0, ',', '.')
                    . ') melebihi sisa tagihan yang tersedia (Rp ' . number_format($availableRemaining, 0, ',', '.')
                    . ')' . $detail . '. Pilih Tukar Barang, atau gunakan Refund Tunai / Transfer jika sudah ada pembayaran.',
            ]);
        }
    }

    private function assertRefundAllowed(
        Order $lockedOrder,
        ?Payment $payment,
        float $returnAmount,
        ?int $excludeReturnId = null
    ): void {
        $paidAmount = $lockedOrder->effectivePaidAmount();
        if (!$payment || $paidAmount <= 0.01) {
            throw ValidationException::withMessages([
                'resolution' => 'Refund Tunai / Transfer hanya tersedia untuk nota yang sudah lunas atau sudah memiliki pembayaran. Gunakan Potong Tagihan atau Tukar Barang.',
            ]);
        }

        $existingRefundQuery = OrderReturn::where('order_id', $lockedOrder->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereIn('resolution', ['refund_cash', 'refund_transfer']);

        if ($excludeReturnId !== null) {
            $existingRefundQuery->where('id', '!=', $excludeReturnId);
        }

        $alreadyRefundedOrPending = round((float) $existingRefundQuery->sum('total_return_amount'), 2);
        $availableRefundable = max(0.0, round($paidAmount - $alreadyRefundedOrPending, 2));

        if ($returnAmount > $availableRefundable + 0.01) {
            throw ValidationException::withMessages([
                'resolution' => 'Nominal Refund (Rp ' . number_format($returnAmount, 0, ',', '.')
                    . ') melebihi nominal pembayaran yang dapat direfund (Rp ' . number_format($availableRefundable, 0, ',', '.') . ').',
            ]);
        }
    }

    private function syncOrderAfterApproval(
        Order $lockedOrder,
        ?Payment $payment,
        OrderReturn $orderReturn,
        User $admin
    ): void {
        $lockedOrder->unsetRelation('returns');
        $amtFmt = 'Rp ' . number_format((float) $orderReturn->total_return_amount, 0, ',', '.');
        $logLine = 'Retur #' . $orderReturn->return_number . ' disetujui ('
            . $orderReturn->returnTypeLabel() . ' · ' . $orderReturn->resolutionLabel()
            . ' ' . $amtFmt . ') oleh ' . $admin->name . ' pada ' . now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';

        if ($payment && $orderReturn->resolution === 'deduct_bill') {
            $newNet = $lockedOrder->netAmount();
            $currentPaid = max(0.0, (float) ($payment->paid_amount ?? 0));
            $newRemaining = max(0.0, round($newNet - $currentPaid, 2));

            if ($newRemaining <= 0.01) {
                // JANGAN pernah mencampur potongan retur ke kolom paid_amount agar rekonsiliasi kas tetap akurat.
                if ($payment->payment_status !== 'paid') {
                    $payment->update([
                        'payment_status' => 'paid',
                    ]);
                }
                if ($currentPaid <= 0.01 && $newNet <= 0.01) {
                    $logLine .= ' · Tagihan tertutup penuh oleh retur (kas/transfer diterima: Rp 0)';
                } elseif ($currentPaid > $newNet + 0.01) {
                    $overpaid = round($currentPaid - $newNet, 2);
                    $logLine .= ' · Tagihan Lunas (kelebihan bayar Rp ' . number_format($overpaid, 0, ',', '.') . ' perlu rekonsiliasi/refund)';
                } else {
                    $logLine .= ' · Tagihan menjadi Lunas (kas/transfer diterima tetap Rp ' . number_format($currentPaid, 0, ',', '.') . ')';
                }
            } else {
                $logLine .= ' · Sisa tagihan: Rp ' . number_format($newRemaining, 0, ',', '.');
            }
        }

        $existingNotes = trim((string) ($lockedOrder->notes ?? ''));
        $lockedOrder->update([
            'notes' => $existingNotes !== '' ? $existingNotes . "\n" . $logLine : $logLine,
        ]);
    }

    private function storePhoto(UploadedFile $uploadedFile): string
    {
        return app(MediaStorageService::class)->storeUploadedFile($uploadedFile, 'returns');
    }
}
