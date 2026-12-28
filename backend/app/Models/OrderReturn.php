<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderReturn extends Model
{
    use HasFactory;

    public const TYPES = [
        'delivery' => 'Retur Kiriman',
        'billing' => 'Retur Tagihan',
    ];

    public const RESOLUTIONS = [
        'deduct_bill' => 'Potong Tagihan',
        'replace_goods' => 'Tukar Barang',
        'refund_cash' => 'Refund Tunai',
        'refund_transfer' => 'Refund Transfer',
    ];

    public const STATUSES = [
        'pending' => 'Menunggu',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
    ];

    public const CONDITIONS = [
        'damaged' => 'Rusak / Kemasan Bocor',
        'expired' => 'Mendekati / Lewat Kadaluwarsa',
        'good' => 'Baik (Salah Kirim)',
        'missing' => 'Kurang Kirim',
    ];

    public const REASONS = [
        'Barang rusak / kemasan bocor saat pengiriman',
        'Produk mendekati atau lewat tanggal kadaluwarsa',
        'Salah kirim item atau satuan',
        'Jumlah kiriman kurang dari nota',
        'Selisih harga / salah hitung tagihan',
        'Penyesuaian diskon / potongan tagihan',
        'Lainnya',
    ];

    protected $fillable = [
        'return_number',
        'order_id',
        'store_id',
        'user_id',
        'return_type',
        'resolution',
        'status',
        'total_return_amount',
        'reason',
        'notes',
        'admin_note',
        'photo_url',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'total_return_amount' => 'float',
        'approved_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items()
    {
        return $this->hasMany(OrderReturnItem::class);
    }

    public function returnTypeLabel(): string
    {
        return self::TYPES[$this->return_type] ?? ucfirst((string) $this->return_type);
    }

    public function resolutionLabel(): string
    {
        return self::RESOLUTIONS[$this->resolution] ?? ucfirst((string) $this->resolution);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function resolvedPhotoUrl(): ?string
    {
        if (!$this->photo_url) {
            return null;
        }
        if (str_starts_with($this->photo_url, 'data:') || str_starts_with($this->photo_url, 'http')) {
            return $this->photo_url;
        }
        return url('storage/' . $this->photo_url);
    }
}
