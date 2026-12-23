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

        // 2. Seed katalog 147 produk + PDF limit harga secara batch (1 query insert),
        //    hanya menambahkan nama produk yang belum ada sehingga edit Admin tidak tertimpa
        //    dan aman dari timeout serverless lintas region.
        $catalogPath = database_path('seeders/data/products_catalog.json');
        if (!is_file($catalogPath)) {
            return;
        }

        $items = json_decode((string) file_get_contents($catalogPath), true);
        if (!is_array($items) || empty($items)) {
            return;
        }

        $existingNames = array_fill_keys(Product::pluck('product_name')->all(), true);
        $now = now();
        $toInsert = [];

        foreach ($items as $item) {
            $name = (string) ($item['product_name'] ?? '');
            if ($name === '' || isset($existingNames[$name])) {
                continue;
            }
            $existingNames[$name] = true;
            $sku = $item['sku'] ?? null;
            $principle = $item['principle'] ?? null;
            $category = $item['category'] ?? null;
            $rawDesc = trim((string) ($item['description'] ?? ''));
            $notes = [];
            if ($rawDesc !== '') {
                foreach (array_map('trim', explode('|', $rawDesc)) as $part) {
                    if ($part === '') {
                        continue;
                    }
                    if (preg_match('/^Kode:\s*(.+)$/i', $part, $m)) {
                        $sku = $sku ?: trim($m[1]);
                    } elseif (preg_match('/^Principle:\s*(.+)$/i', $part, $m)) {
                        $principle = $principle ?: trim($m[1]);
                    } elseif (preg_match('/^Kategori:\s*(.+)$/i', $part, $m)) {
                        $category = $category ?: trim($m[1]);
                    } elseif (!preg_match('/^Isi:\s*(.+)$/i', $part)) {
                        $notes[] = $part;
                    }
                }
            }

            $toInsert[] = [
                'product_name' => $name,
                'sku' => $sku !== '' ? $sku : null,
                'principle' => $principle !== '' ? $principle : null,
                'category' => $category !== '' ? $category : null,
                'description' => !empty($notes) ? implode(' | ', $notes) : null,
                'packs_per_box' => $item['packs_per_box'] ?? null,
                'pcs_per_box' => $item['pcs_per_box'] ?? null,
                'pcs_unit_label' => $item['pcs_unit_label'] ?? null,
                'price_pcs' => (float) ($item['price_pcs'] ?? 0),
                'price_pack' => (float) ($item['price_pack'] ?? 0),
                'limit_price_pack' => $item['limit_price_pack'] ?? null,
                'price_box' => (float) ($item['price_box'] ?? 0),
                'limit_price_box' => $item['limit_price_box'] ?? null,
                'is_active' => (bool) ($item['is_active'] ?? true),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (!empty($toInsert)) {
            foreach (array_chunk($toInsert, 100) as $chunk) {
                Product::insertOrIgnore($chunk);
            }
        }
    }
}
