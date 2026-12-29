<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CleanupLegacyDataSeeder extends Seeder
{
    public const KEEP_SALES_USERNAMES = [
        'andriana',
        'emi',
        'yusdi',
        'alberto',
    ];

    public function run(): void
    {
        // Hanya jalankan pembersihan apabila akun sales lama (bukan dari Excel) atau toko non-Excel masih ada
        $oldSalesIds = DB::table('users')
            ->where('role', 'sales')
            ->whereNotIn('username', self::KEEP_SALES_USERNAMES)
            ->pluck('id')
            ->all();

        $oldStoresCount = DB::table('stores')
            ->whereNull('store_code')
            ->count();

        $ordersCount = DB::table('orders')->count();
        $visitsCount = DB::table('visits')->count();

        if (empty($oldSalesIds) && $oldStoresCount === 0 && $ordersCount === 0 && $visitsCount === 0) {
            return;
        }

        DB::transaction(function () use ($oldSalesIds) {
            // 1. Hapus seluruh data penjualan, retur, pembayaran, dan kunjungan lama
            DB::table('order_return_items')->delete();
            DB::table('order_returns')->delete();
            DB::table('payments')->delete();
            DB::table('order_items')->delete();
            DB::table('orders')->delete();
            DB::table('visits')->delete();

            // 2. Hapus toko lama yang bukan berasal dari Excel (store_code IS NULL)
            DB::table('stores')->whereNull('store_code')->delete();

            // 3. Hapus token & akun sales lama (admin & 4 sales Excel tetap dipertahankan)
            if (!empty($oldSalesIds)) {
                DB::table('stores')->whereIn('user_id', $oldSalesIds)->delete();
                DB::table('personal_access_tokens')
                    ->whereIn('tokenable_id', $oldSalesIds)
                    ->where('tokenable_type', 'App\\Models\\User')
                    ->delete();
                DB::table('users')->whereIn('id', $oldSalesIds)->delete();
            }
        });
    }
}
