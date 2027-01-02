<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderDiscountLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'order_item_id',
        'user_id',
        'old_discount_percentage',
        'new_discount_percentage',
        'old_discount_amount',
        'new_discount_amount',
        'old_subtotal',
        'new_subtotal',
        'old_order_total',
        'new_order_total',
        'unit_price',
        'limit_price',
        'overpayment_amount',
        'reason',
    ];

    protected $casts = [
        'old_discount_percentage' => 'float',
        'new_discount_percentage' => 'float',
        'old_discount_amount' => 'float',
        'new_discount_amount' => 'float',
        'old_subtotal' => 'float',
        'new_subtotal' => 'float',
        'old_order_total' => 'float',
        'new_order_total' => 'float',
        'unit_price' => 'float',
        'limit_price' => 'float',
        'overpayment_amount' => 'float',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
