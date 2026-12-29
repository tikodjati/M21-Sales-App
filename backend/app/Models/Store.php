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
     * (mis. terakhir JOG-0001 -> JOG-0002, atau JOG-0002320 -> JOG-0002321).
     */
    public static function generateNextStoreCode(): string
    {
        $maxNum = 0;
        $codes = static::query()->whereNotNull('store_code')->pluck('store_code');
        foreach ($codes as $code) {
            if (preg_match('/^JOG-000(\d+)$/i', trim((string) $code), $m)) {
                $num = (int) $m[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }

        return 'JOG-000' . ($maxNum + 1);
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
