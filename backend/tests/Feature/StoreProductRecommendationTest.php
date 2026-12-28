<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreProductRecommendationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $username, string $name, string $role): User
    {
        return User::create([
            'username' => $username,
            'name' => $name,
            'password' => $role === 'admin' ? 'admin123' : 'sales123',
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function createOrderWithItems(User $sales, Store $store, string $number, int $daysAgo, array $lines): array
    {
        $total = 0;
        foreach ($lines as $line) {
            $total += $line['quantity'] * $line['unit_price'];
        }

        $order = Order::create([
            'order_number' => $number,
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => $total,
            'order_status' => 'approved',
        ]);
        $dt = now()->subDays($daysAgo);
        $order->forceFill(['created_at' => $dt, 'updated_at' => $dt])->save();

        $createdItems = [];
        foreach ($lines as $line) {
            $createdItems[] = OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $line['product']->id,
                'unit' => $line['unit'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'is_discount_requested' => false,
                'discount_percentage' => 0,
                'discount_amount' => 0,
                'subtotal' => $line['quantity'] * $line['unit_price'],
            ]);
        }

        return [$order, $createdItems];
    }

    public function test_dss_generates_restock_cross_sell_category_fit_and_respects_guards(): void
    {
        $admin = $this->createUser('admin', 'Admin M21', 'admin');
        $sales1 = $this->createUser('sales1', 'Budi Sales', 'sales');
        $sales2 = $this->createUser('sales2', 'Rina Sales', 'sales');

        $storeA = Store::create([
            'user_id' => $sales1->id,
            'store_name' => 'Toko Utama Jaya',
            'owner_name' => 'Pak Joko',
            'phone_number' => '081100001001',
            'address' => 'Jl. Magelang KM 3',
            'latitude' => -7.76,
            'longitude' => 110.36,
        ]);

        $peer1 = Store::create([
            'user_id' => $sales2->id,
            'store_name' => 'Toko Rahasia Rival Satu',
            'owner_name' => 'Bu Sari',
            'phone_number' => '081100001002',
            'address' => 'Jl. Solo KM 8',
            'latitude' => -7.78,
            'longitude' => 110.42,
        ]);

        $peer2 = Store::create([
            'user_id' => $sales1->id,
            'store_name' => 'Toko Rekan Dua',
            'owner_name' => 'Pak Dedi',
            'phone_number' => '081100001003',
            'address' => 'Jl. Bantul KM 4',
            'latitude' => -7.83,
            'longitude' => 110.35,
        ]);

        $pRestock = Product::create([
            'sku' => 'KOP-01',
            'principle' => 'M21 KOPI',
            'category' => 'MINUMAN',
            'product_name' => 'Kopi M21 Signature',
            'price_pcs' => 0,
            'price_pack' => 140000,
            'price_box' => 520000,
            'is_active' => true,
        ]);

        $pHighReturn = Product::create([
            'sku' => 'WAF-BAD',
            'principle' => 'SNACK CO',
            'category' => 'SNACK',
            'product_name' => 'Wafer Sering Retur',
            'price_pcs' => 0,
            'price_pack' => 80000,
            'price_box' => 300000,
            'is_active' => true,
        ]);

        $pCrossSell = Product::create([
            'sku' => 'TEH-02',
            'principle' => 'TEH NUSANTARA',
            'category' => 'MINUMAN',
            'product_name' => 'Teh Melati Premium',
            'price_pcs' => 0,
            'price_pack' => 95000,
            'price_box' => 360000,
            'is_active' => true,
        ]);

        $pCategoryFit = Product::create([
            'sku' => 'KOP-03',
            'principle' => 'M21 KOPI',
            'category' => 'MINUMAN',
            'product_name' => 'Kopi M21 Tubruk',
            'price_pcs' => 0,
            'price_pack' => 125000,
            'price_box' => 480000,
            'is_active' => true,
        ]);

        $pInactive = Product::create([
            'sku' => 'OLD-99',
            'principle' => 'M21 KOPI',
            'category' => 'MINUMAN',
            'product_name' => 'Produk Nonaktif Lama',
            'price_pcs' => 0,
            'price_pack' => 70000,
            'price_box' => 250000,
            'is_active' => false,
        ]);

        // Store A membeli pRestock 35 hari lalu dan 19 hari lalu (interval 16 hari -> sudah waktunya restock!)
        $this->createOrderWithItems($sales1, $storeA, 'M21-REC-001', 35, [
            ['product' => $pRestock, 'unit' => 'box', 'quantity' => 2, 'unit_price' => 520000],
        ]);
        [$order2, $items2] = $this->createOrderWithItems($sales1, $storeA, 'M21-REC-002', 19, [
            ['product' => $pRestock, 'unit' => 'box', 'quantity' => 2, 'unit_price' => 520000],
            ['product' => $pHighReturn, 'unit' => 'pack', 'quantity' => 3, 'unit_price' => 80000],
        ]);

        // 2 dari 3 pack pHighReturn diretur & disetujui (>= 50% return rate -> harus diblok dari rekomendasi restock)
        $ret = OrderReturn::create([
            'return_number' => 'RET-REC-01',
            'order_id' => $order2->id,
            'store_id' => $storeA->id,
            'user_id' => $sales1->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'status' => 'approved',
            'total_return_amount' => 160000,
            'reason' => 'Kemasan remuk',
            'approved_by' => $admin->id,
            'approved_at' => now()->subDays(18),
        ]);
        OrderReturnItem::create([
            'order_return_id' => $ret->id,
            'order_item_id' => $items2[1]->id,
            'product_id' => $pHighReturn->id,
            'unit' => 'pack',
            'quantity' => 2,
            'unit_price' => 80000,
            'item_condition' => 'damaged',
            'subtotal' => 160000,
        ]);

        // Peer 1 & Peer 2 membeli pRestock + pCrossSell (+ pInactive yang harus tetap diabaikan)
        $this->createOrderWithItems($sales2, $peer1, 'M21-REC-003', 10, [
            ['product' => $pRestock, 'unit' => 'box', 'quantity' => 1, 'unit_price' => 520000],
            ['product' => $pCrossSell, 'unit' => 'pack', 'quantity' => 4, 'unit_price' => 95000],
            ['product' => $pInactive, 'unit' => 'pack', 'quantity' => 2, 'unit_price' => 70000],
        ]);
        $this->createOrderWithItems($sales1, $peer2, 'M21-REC-004', 7, [
            ['product' => $pRestock, 'unit' => 'box', 'quantity' => 1, 'unit_price' => 520000],
            ['product' => $pCrossSell, 'unit' => 'pack', 'quantity' => 3, 'unit_price' => 95000],
        ]);

        // 1. Sales pemilik toko memperoleh rekomendasi multi-sinyal
        Sanctum::actingAs($sales1);
        $res = $this->getJson("/api/stores/{$storeA->id}/recommendations");
        $res->assertOk()
            ->assertJsonPath('meta.mode', 'personalized');

        $recs = collect($res->json('data'))->keyBy('product_id');

        $this->assertTrue($recs->has($pRestock->id), 'Produk langganan jatuh tempo harus direkomendasikan restock');
        $this->assertSame('restock', $recs[$pRestock->id]['strategy']);
        $this->assertSame('box', $recs[$pRestock->id]['suggested_unit']);
        $this->assertSame(2, $recs[$pRestock->id]['suggested_quantity']);
        $this->assertGreaterThanOrEqual(74, $recs[$pRestock->id]['score']);

        $this->assertTrue($recs->has($pCrossSell->id), 'Produk co-occurrence harus direkomendasikan cross-sell');
        $this->assertSame('cross_sell', $recs[$pCrossSell->id]['strategy']);
        $this->assertStringContainsString('2 toko lain', $recs[$pCrossSell->id]['reason']);
        $this->assertStringNotContainsString('Toko Rahasia Rival Satu', $recs[$pCrossSell->id]['reason']);

        $this->assertTrue($recs->has($pCategoryFit->id), 'Produk satu principle/kategori harus direkomendasikan');
        $this->assertSame('category_fit', $recs[$pCategoryFit->id]['strategy']);

        $this->assertFalse($recs->has($pHighReturn->id), 'Produk dengan retur >= 50% tidak boleh direkomendasikan restock');
        $this->assertFalse($recs->has($pInactive->id), 'Produk nonaktif tidak boleh direkomendasikan');

        // 2. BR-01: Sales lain ditolak (403)
        Sanctum::actingAs($sales2);
        $this->getJson("/api/stores/{$storeA->id}/recommendations")->assertForbidden();

        // 3. Admin bebas melihat semua toko + panel SPK muncul di Web Admin
        Sanctum::actingAs($admin);
        $this->getJson("/api/stores/{$storeA->id}/recommendations")->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.stores.show', $storeA))
            ->assertOk()
            ->assertSee('Rekomendasi Penawaran Produk (SPK)')
            ->assertSee('Kopi M21 Signature')
            ->assertSee('Teh Melati Premium')
            ->assertSee('Restock Rutin')
            ->assertSee('Tawaran Baru');
    }

    public function test_cold_start_store_receives_trending_territory_recommendations(): void
    {
        $sales1 = $this->createUser('sales1', 'Budi Sales', 'sales');

        $newStore = Store::create([
            'user_id' => $sales1->id,
            'store_name' => 'Toko Baru Buka',
            'owner_name' => 'Ibu Rina',
            'phone_number' => '081100002001',
            'address' => 'Jl. Kaliurang KM 9',
            'latitude' => -7.72,
            'longitude' => 110.40,
        ]);

        $peerStore = Store::create([
            'user_id' => $sales1->id,
            'store_name' => 'Toko Lama Binaan',
            'owner_name' => 'Pak Hadi',
            'phone_number' => '081100002002',
            'address' => 'Jl. Kaliurang KM 7',
            'latitude' => -7.74,
            'longitude' => 110.39,
        ]);

        $bestSeller = Product::create([
            'sku' => 'BEST-01',
            'principle' => 'M21 FOOD',
            'category' => 'FOOD',
            'product_name' => 'Biskuit Laris M21',
            'price_pcs' => 0,
            'price_pack' => 110000,
            'price_box' => 420000,
            'is_active' => true,
        ]);

        $this->createOrderWithItems($sales1, $peerStore, 'M21-COLD-001', 5, [
            ['product' => $bestSeller, 'unit' => 'pack', 'quantity' => 5, 'unit_price' => 110000],
        ]);

        Sanctum::actingAs($sales1);
        $res = $this->getJson("/api/stores/{$newStore->id}/recommendations");
        $res->assertOk()
            ->assertJsonPath('meta.mode', 'cold_start')
            ->assertJsonPath('data.0.product_id', $bestSeller->id)
            ->assertJsonPath('data.0.strategy', 'trending');
    }
}
