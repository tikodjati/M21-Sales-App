<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'user_id',
        'store_id',
        'visit_id',
        'total_amount',
        'order_status',
        'notes',
    ];

    protected $casts = [
        'total_amount' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    public function returns()
    {
        return $this->hasMany(OrderReturn::class)->latest();
    }

    public function settlements()
    {
        return $this->hasMany(PaymentSettlement::class)->latest();
    }

    public function discountLogs()
    {
        return $this->hasMany(OrderDiscountLog::class)->latest();
    }

    public function overpaymentAmount(): float
    {
        $payment = $this->payment;
        if (!$payment) {
            return 0.0;
        }
        $rawPaid = (float) ($payment->paid_amount ?? 0);
        return max(0.0, round($rawPaid - $this->netAmount(), 2));
    }

    public function pendingSettlementCount(): int
    {
        if ($this->relationLoaded('settlements')) {
            return $this->settlements->where('status', 'pending')->count();
        }
        return $this->settlements()->where('status', 'pending')->count();
    }

    public function pendingSettlementAmount(): float
    {
        if ($this->relationLoaded('settlements')) {
            return round((float) $this->settlements->where('status', 'pending')->sum('amount'), 2);
        }
        return round((float) $this->settlements()->where('status', 'pending')->sum('amount'), 2);
    }

    /**
     * Total potongan tagihan dari retur yang sudah disetujui (resolution = deduct_bill).
     */
    public function approvedReturnDeduction(): float
    {
        if ($this->relationLoaded('returns')) {
            return round((float) $this->returns
                ->filter(fn (OrderReturn $r) => $r->status === 'approved' && $r->resolution === 'deduct_bill')
                ->sum('total_return_amount'), 2);
        }

        return round((float) $this->returns()
            ->where('status', 'approved')
            ->where('resolution', 'deduct_bill')
            ->sum('total_return_amount'), 2);
    }

    /**
     * Total nilai retur disetujui yang mengurangi omzet bersih (selain tukar barang).
     */
    public function approvedFinancialReturnTotal(): float
    {
        $financialResolutions = ['deduct_bill', 'refund_cash', 'refund_transfer'];

        if ($this->relationLoaded('returns')) {
            return round((float) $this->returns
                ->filter(fn (OrderReturn $r) => $r->status === 'approved' && in_array($r->resolution, $financialResolutions, true))
                ->sum('total_return_amount'), 2);
        }

        return round((float) $this->returns()
            ->where('status', 'approved')
            ->whereIn('resolution', $financialResolutions)
            ->sum('total_return_amount'), 2);
    }

    /**
     * Total seluruh retur yang disetujui pada nota ini (termasuk tukar barang).
     */
    public function approvedReturnTotal(): float
    {
        if ($this->relationLoaded('returns')) {
            return round((float) $this->returns
                ->filter(fn (OrderReturn $r) => $r->status === 'approved')
                ->sum('total_return_amount'), 2);
        }

        return round((float) $this->returns()
            ->where('status', 'approved')
            ->sum('total_return_amount'), 2);
    }

    /**
     * Tagihan bersih setelah dipotong retur deduct_bill yang disetujui.
     */
    public function netAmount(): float
    {
        return max(0.0, round((float) $this->total_amount - $this->approvedReturnDeduction(), 2));
    }

    /**
     * Nominal kas/transfer yang benar-benar diterima (tidak dicampur potongan retur).
     */
    public function effectivePaidAmount(): float
    {
        $payment = $this->payment;
        $net = $this->netAmount();
        if (!$payment) {
            return 0.0;
        }
        $rawPaid = max(0.0, round((float) ($payment->paid_amount ?? 0), 2));
        if ($payment->payment_status === 'paid') {
            // Untuk data legacy paid tanpa paid_amount & tanpa retur potong tagihan, fallback ke $net.
            if ($rawPaid <= 0.01 && $this->approvedReturnDeduction() <= 0.01) {
                return $net;
            }
            return min($net, $rawPaid);
        }
        return min($net, $rawPaid);
    }

    /**
     * True bila tagihan menjadi nol/tertutup murni oleh potongan retur tanpa kas/transfer masuk.
     */
    public function isSettledByReturn(): bool
    {
        $payment = $this->payment;
        if (!$payment || $payment->payment_status !== 'paid') {
            return false;
        }
        return $this->netAmount() <= 0.01
            && (float) ($payment->paid_amount ?? 0) <= 0.01
            && $this->approvedReturnDeduction() > 0.01;
    }

    /**
     * Sisa tagihan yang masih harus dibayar setelah potongan retur dan cicilan.
     */
    public function remainingAmount(): float
    {
        if ($this->order_status === 'cancelled') {
            return 0.0;
        }
        return max(0.0, round($this->netAmount() - $this->effectivePaidAmount(), 2));
    }

    public function isOverdue(): bool
    {
        if ($this->order_status === 'cancelled') {
            return false;
        }
        $payment = $this->payment;
        if (!$payment || $payment->payment_status === 'paid' || $this->remainingAmount() <= 0.01) {
            return false;
        }
        if ($payment->payment_status === 'overdue') {
            return true;
        }
        return $payment->payment_method === 'tempo'
            && $payment->due_date
            && now('Asia/Jakarta')->startOfDay()->greaterThan(
                $payment->due_date->copy()->timezone('Asia/Jakarta')->startOfDay()
            );
    }

    public function pendingReturnCount(): int
    {
        if ($this->relationLoaded('returns')) {
            return $this->returns->where('status', 'pending')->count();
        }
        return $this->returns()->where('status', 'pending')->count();
    }

    public function hasActiveReturns(): bool
    {
        if ($this->relationLoaded('returns')) {
            return $this->returns->contains(fn (OrderReturn $r) => in_array($r->status, ['pending', 'approved'], true));
        }
        return $this->returns()->whereIn('status', ['pending', 'approved'])->exists();
    }

    /**
     * Jumlah qty suatu order_item yang sudah diretur (pending atau approved).
     */
    public function returnedQuantityForItem(int $orderItemId): int
    {
        if ($this->relationLoaded('returns')) {
            return (int) $this->returns
                ->filter(fn (OrderReturn $r) => in_array($r->status, ['pending', 'approved'], true))
                ->flatMap(fn (OrderReturn $r) => $r->relationLoaded('items') ? $r->items : $r->items()->get())
                ->where('order_item_id', $orderItemId)
                ->sum('quantity');
        }

        return (int) OrderReturnItem::where('order_item_id', $orderItemId)
            ->whereHas('orderReturn', fn ($q) => $q->whereIn('status', ['pending', 'approved']))
            ->sum('quantity');
    }
}
