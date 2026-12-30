<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTimelineEvent extends Model
{
    use HasFactory;

    public const TYPE_SHIFT_START = 'shift_start';
    public const TYPE_LOCATION_PING = 'location_ping';
    public const TYPE_CHECKIN = 'checkin';
    public const TYPE_DEVIATION_CHECKIN = 'deviation_checkin';
    public const TYPE_CHECKIN_CANCEL = 'checkin_cancel';
    public const TYPE_ORDER = 'order';
    public const TYPE_PAYMENT = 'payment';
    public const TYPE_RETURN = 'return';
    public const TYPE_NEW_STORE = 'new_store';
    public const TYPE_SHIFT_END = 'shift_end';

    protected $fillable = [
        'user_id',
        'sales_shift_id',
        'store_id',
        'event_type',
        'title',
        'description',
        'amount',
        'latitude',
        'longitude',
        'is_deviation',
        'recorded_at',
        'meta',
    ];

    protected $casts = [
        'amount' => 'float',
        'latitude' => 'float',
        'longitude' => 'float',
        'is_deviation' => 'boolean',
        'recorded_at' => 'datetime',
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(SalesShift::class, 'sales_shift_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function typeLabel(): string
    {
        return match ($this->event_type) {
            self::TYPE_SHIFT_START => 'Mulai Perjalanan',
            self::TYPE_LOCATION_PING => 'Titik Lokasi',
            self::TYPE_CHECKIN => 'Check-in Toko',
            self::TYPE_DEVIATION_CHECKIN => 'Check-in Deviasi',
            self::TYPE_CHECKIN_CANCEL => 'Batal Check-in',
            self::TYPE_ORDER => 'Buat Pesanan',
            self::TYPE_PAYMENT => 'Terima Pembayaran',
            self::TYPE_RETURN => 'Ajukan Retur',
            self::TYPE_NEW_STORE => 'Tambah Toko Baru',
            self::TYPE_SHIFT_END => 'Akhiri Perjalanan',
            default => ucfirst(str_replace('_', ' ', (string) $this->event_type)),
        };
    }
}
