<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Store extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'store_code',
        'store_name',
        'owner_name',
        'phone_number',
        'address',
        'district',
        'latitude',
        'longitude',
        'maps_url',
        'visit_schedule',
        'store_image_url',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /**
     * Menghasilkan kode toko berurutan mengikuti format JOG-000xxxx
     * (mis. terakhir JOG-0001 -> JOG-0002, JOG-0002320 -> JOG-0002321, JOG-0010000 -> JOG-0010001).
     */
    public static function generateNextStoreCode(): string
    {
        $maxNum = 0;
        $codes = static::query()->whereNotNull('store_code')->pluck('store_code');
        foreach ($codes as $code) {
            if (preg_match('/^JOG-(\d+)$/i', trim((string) $code), $m)) {
                $num = (int) $m[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }

        $next = $maxNum + 1;
        return $next < 10000
            ? 'JOG-000' . $next
            : 'JOG-' . str_pad((string) $next, 7, '0', STR_PAD_LEFT);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function visits()
    {
        return $this->hasMany(Visit::class);
    }
}
