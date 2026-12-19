<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class TrialCatalogSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Akun default untuk masa percobaan (idempoten, tidak menimpa password jika sudah diubah)
        User::firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Administrator M21',
                'password' => 'admin123',
                'role' => 'admin',
                'status' => 'active',
            ]
        );

        User::firstOrCreate(
            ['username' => 'sales1'],
            [
                'name' => 'Budi Pratama',
                'password' => 'sales123',
                'role' => 'sales',
                'status' => 'active',
            ]
        );

        // 2. Seed katalog 147 produk + PDF limit harga hanya saat tabel masih kosong
        //    sehingga perubahan yang dibuat Admin selama trial tidak tertimpa saat restart.
        if (Product::count() > 0) {
            return;
        }

        $catalogPath = database_path('seeders/data/products_catalog.json');
        if (!is_file($catalogPath)) {
            return;
        }

        $items = json_decode((string) file_get_contents($catalogPath), true);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if (empty($item['product_name'])) {
                continue;
            }
            Product::updateOrCreate(
                ['product_name' => $item['product_name']],
                [
                    'description' => $item['description'] ?? null,
                    'packs_per_box' => $item['packs_per_box'] ?? null,
                    'pcs_per_box' => $item['pcs_per_box'] ?? null,
                    'pcs_unit_label' => $item['pcs_unit_label'] ?? null,
                    'price_pcs' => (float) ($item['price_pcs'] ?? 0),
                    'price_pack' => (float) ($item['price_pack'] ?? 0),
                    'limit_price_pack' => $item['limit_price_pack'] ?? null,
                    'price_box' => (float) ($item['price_box'] ?? 0),
                    'limit_price_box' => $item['limit_price_box'] ?? null,
                    'is_active' => (bool) ($item['is_active'] ?? true),
                ]
            );
        }
    }
}
