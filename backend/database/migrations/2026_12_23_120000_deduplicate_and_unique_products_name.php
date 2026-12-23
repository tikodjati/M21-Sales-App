<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hapus baris produk duplikat akibat race condition cold start (pertahankan id terkecil per product_name)
        $keepIds = DB::table('products')
            ->selectRaw('MIN(id) as keep_id')
            ->groupBy('product_name')
            ->pluck('keep_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (!empty($keepIds)) {
            $referencedIds = [];
            if (Schema::hasTable('order_items')) {
                $referencedIds = DB::table('order_items')
                    ->distinct()
                    ->pluck('product_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }

            $protectedIds = array_values(array_unique(array_merge($keepIds, $referencedIds)));
            DB::table('products')->whereNotIn('id', $protectedIds)->delete();
        }

        // Pasang unique constraint agar concurrent seeding tidak pernah bisa membuat duplikat lagi
        $hasDuplicates = DB::table('products')
            ->select('product_name')
            ->groupBy('product_name')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (!$hasDuplicates) {
            Schema::table('products', function (Blueprint $table) {
                $table->unique('product_name', 'products_product_name_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_product_name_unique');
        });
    }
};
