<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_name',
        'sku',
        'principle',
        'category',
        'description',
        'packs_per_box',
        'pcs_per_box',
        'pcs_unit_label',
        'price_pcs',
        'price_pack',
        'limit_price_pack',
        'price_box',
        'limit_price_box',
        'is_active',
    ];

    protected $casts = [
        'packs_per_box' => 'integer',
        'pcs_per_box' => 'integer',
        'price_pcs' => 'float',
        'price_pack' => 'float',
        'limit_price_pack' => 'float',
        'price_box' => 'float',
        'limit_price_box' => 'float',
        'is_active' => 'boolean',
    ];

    public function limitPriceForUnit(string $unit): ?float
    {
        return match (strtolower($unit)) {
            'box' => $this->limit_price_box > 0 ? (float) $this->limit_price_box : null,
            'pack' => $this->limit_price_pack > 0 ? (float) $this->limit_price_pack : null,
            default => null,
        };
    }

    public function maxDiscountPercentForUnit(string $unit, ?float $unitPrice = null): ?float
    {
        $limit = $this->limitPriceForUnit($unit);
        $base = $unitPrice ?? match (strtolower($unit)) {
            'box' => (float) $this->price_box,
            'pack' => (float) $this->price_pack,
            default => 0.0,
        };
        if ($limit === null || $base <= 0 || $limit >= $base) {
            return $limit !== null && $base > 0 ? 0.0 : null;
        }
        return round((($base - $limit) / $base) * 100, 1);
    }

    public function packagingSummary(): ?string
    {
        $parts = [];
        if ($this->packs_per_box > 0) {
            $parts[] = $this->packs_per_box . ' Pack';
        }
        if ($this->pcs_per_box > 0) {
            $label = $this->pcs_unit_label ?: 'PCS';
            $parts[] = $this->pcs_per_box . ' ' . $label;
        }
        return empty($parts) ? null : implode(' / ', $parts);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }
}
