<?php

namespace App\Models;

use App\Services\MediaStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentSettlement extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'payment_id',
        'user_id',
        'amount',
        'method',
        'status',
        'proof_url',
        'note',
        'admin_note',
        'verified_by',
        'verified_at',
    ];

    protected $casts = [
        'amount' => 'float',
        'verified_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function resolvedProofUrl(): ?string
    {
        return app(MediaStorageService::class)->resolveUrl($this->proof_url);
    }

    public function methodLabel(): string
    {
        return $this->method === 'transfer' ? 'Transfer BRI' : 'Tunai (Cash)';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'approved' => 'Terverifikasi',
            'rejected' => 'Ditolak',
            default => 'Menunggu Verifikasi',
        };
    }
}
