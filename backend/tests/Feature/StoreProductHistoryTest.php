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

class StoreProductHistoryTest extends TestCase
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

    private function seedStoreHistoryFixture(): array
    {
        $admin = $this->createUser('admin', 'Admin M21', 'admin');
        $sales1 = $this->createUser('sales1', 'Budi Sales', 'sales');
        $sales2 = $this->createUser('sales2', 'Rina Sales', 'sales');

        $store = Store::create([
            'user_id' => $sales1->id,
            'store_name' => 'Toko Rejeki Jaya',
            'owner_name' => 'Pak Slamet',
            'phone_number' => '081234569901',
            'address' => 'Jl. Parangtritis KM 4, Bantul',
            'latitude' => -7.825,
            'longitude' => 110.365,
        ]);

        $activeProduct = Product::create([
            'sku' => 'KOP-M21',
            'principle' => 'M21 FOOD',
            'category' => 'BEVERAGE',
            'product_name' => 'Kopi M21 Signature',
            'price_pcs' => 0,
            'price_pack' => 145000,
            'price_box' => 540000,
            'is_active' => true,
        ]);

        $inactiveProduct = Product::create([
            'sku' => 'BSK-OLD',
            'principle' => 'M21 FOOD',
            'category' => 'SNACK',
            'product_name' => 'Biskuit Nonaktif Lama',
            'price_pcs' => 0,
            'price_pack' => 90000,
            'price_box' => 350000,
            'is_active' => false,
        ]);

        // Order 1: 45 hari lalu (masuk di 'all' dan '90d', tidak di '30d')
        $orderOld = Order::create([
            'order_number' => 'M21-HIST-0001',
            'user_id' => $sales1->id,
            'store_id' => $store->id,
            'total_amount' => 1270000,
            'order_status' => 'approved',
        ]);
        $oldDate = now()->subDays(45);
        $orderOld->forceFill(['created_at' => $oldDate, 'updated_at' => $oldDate])->save();

        OrderItem::create([
            'order_id' => $orderOld->id,
            'product_id' => $activeProduct->id,
            'unit' => 'box',
            'quantity' => 2,
            'unit_price' => 500000,
            'is_discount_requested' => false,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'subtotal' => 1000000,
        ]);

        OrderItem::create([
            'order_id' => $orderOld->id,
            'product_id' => $inactiveProduct->id,
            'unit' => 'pack',
            'quantity' => 3,
            'unit_price' => 90000,
            'is_discount_requested' => false,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'subtotal' => 270000,
        ]);

        // Order 2: 5 hari lalu (masuk di semua periode), ada 1 box retur approved
        $orderRecent = Order::create([
            'order_number' => 'M21-HIST-0002',
            'user_id' => $sales1->id,
            'store_id' => $store->id,
            'total_amount' => 1560000,
            'order_status' => 'approved',
        ]);
        $recentDate = now()->subDays(5);
        $orderRecent->forceFill(['created_at' => $recentDate, 'updated_at' => $recentDate])->save();

        $recentItem = OrderItem::create([
            'order_id' => $orderRecent->id,
            'product_id' => $activeProduct->id,
            'unit' => 'box',
            'quantity' => 3,
            'unit_price' => 520000,
            'is_discount_requested' => false,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'subtotal' => 1560000,
        ]);

        $approvedReturn = OrderReturn::create([
            'return_number' => 'RET-HIST-0001',
            'order_id' => $orderRecent->id,
            'store_id' => $store->id,
            'user_id' => $sales1->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'status' => 'approved',
            'total_return_amount' => 520000,
            'reason' => '1 box rusak',
            'approved_by' => $admin->id,
            'approved_at' => now()->subDays(4),
        ]);

        OrderReturnItem::create([
            'order_return_id' => $approvedReturn->id,
            'order_item_id' => $recentItem->id,
            'product_id' => $activeProduct->id,
            'unit' => 'box',
            'quantity' => 1,
            'unit_price' => 520000,
            'item_condition' => 'damaged',
            'subtotal' => 520000,
        ]);

        // Order 3: 2 hari lalu tetapi dibatalkan -> HARUS dikecualikan
        $orderCancelled = Order::create([
            'order_number' => 'M21-HIST-CANC',
            'user_id' => $sales1->id,
            'store_id' => $store->id,
            'total_amount' => 5400000,
            'order_status' => 'cancelled',
        ]);
        OrderItem::create([
            'order_id' => $orderCancelled->id,
            'product_id' => $activeProduct->id,
            'unit' => 'box',
            'quantity' => 10,
            'unit_price' => 540000,
            'is_discount_requested' => false,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'subtotal' => 5400000,
        ]);

        return [$admin, $sales1, $sales2, $store, $activeProduct, $inactiveProduct];
    }

    public function test_api_aggregates_store_product_history_with_returns_period_filter_and_territory_isolation(): void
    {
        [$admin, $sales1, $sales2, $store, $activeProduct, $inactiveProduct] = $this->seedStoreHistoryFixture();

        // 1. Sales pemilik toko dapat melihat agregasi lengkap (tanpa order cancelled)
        Sanctum::actingAs($sales1);
        $res = $this->getJson("/api/stores/{$store->id}/product-history");
        $res->assertOk()
            ->assertJsonPath('period', 'all')
            ->assertJsonPath('summary.total_orders', 2)
            ->assertJsonPath('summary.unique_products', 2)
            ->assertJsonPath('summary.total_returned_units', 1)
            ->assertJsonPath('summary.total_units', 7);

        $data = $res->json('data');
        $this->assertCount(2, $data);

        // Urutan pertama: Kopi M21 Signature (paling baru dibeli)
        $this->assertSame($activeProduct->id, $data[0]['product_id']);
        $this->assertSame('box', $data[0]['unit']);
        $this->assertSame(2, $data[0]['order_count']);
        $this->assertSame(5, $data[0]['total_quantity']);
        $this->assertSame(1, $data[0]['returned_quantity']);
        $this->assertSame(4, $data[0]['net_quantity']);
        $this->assertSame(3, $data[0]['last_quantity']);
        $this->assertEquals(520000.0, (float) $data[0]['last_unit_price']);
        $this->assertEquals(540000.0, (float) $data[0]['current_price']);
        $this->assertTrue($data[0]['is_active']);

        // Urutan kedua: Biskuit Nonaktif Lama
        $this->assertSame($inactiveProduct->id, $data[1]['product_id']);
        $this->assertSame('pack', $data[1]['unit']);
        $this->assertSame(1, $data[1]['order_count']);
        $this->assertSame(3, $data[1]['net_quantity']);
        $this->assertFalse($data[1]['is_active']);

        // 2. Filter 30 hari terakhir mengecualikan transaksi 45 hari lalu
        $res30d = $this->getJson("/api/stores/{$store->id}/product-history?period=30d");
        $res30d->assertOk()
            ->assertJsonPath('period', '30d')
            ->assertJsonPath('summary.total_orders', 1)
            ->assertJsonPath('summary.unique_products', 1)
            ->assertJsonPath('data.0.product_id', $activeProduct->id)
            ->assertJsonPath('data.0.net_quantity', 2);

        // 3. Pencarian berdasarkan nama/SKU
        $resSearch = $this->getJson("/api/stores/{$store->id}/product-history?q=BSK-OLD");
        $resSearch->assertOk()
            ->assertJsonPath('summary.unique_products', 1)
            ->assertJsonPath('data.0.product_id', $inactiveProduct->id);

        // 4. BR-01: Sales lain ditolak (403)
        Sanctum::actingAs($sales2);
        $this->getJson("/api/stores/{$store->id}/product-history")
            ->assertForbidden();

        // 5. Admin diizinkan melihat semua toko
        Sanctum::actingAs($admin);
        $this->getJson("/api/stores/{$store->id}/product-history")
            ->assertOk()
            ->assertJsonPath('summary.total_orders', 2);
    }

    public function test_web_admin_store_detail_renders_product_history_and_period_filter(): void
    {
        [$admin, , , $store] = $this->seedStoreHistoryFixture();

        $this->actingAs($admin)
            ->get(route('admin.stores.index'))
            ->assertOk()
            ->assertSee('Toko Rejeki Jaya')
            ->assertSee('Riwayat')
            ->assertSee(route('admin.stores.show', $store), false);

        $this->actingAs($admin)
            ->get(route('admin.stores.show', $store))
            ->assertOk()
            ->assertSee('Toko Rejeki Jaya')
            ->assertSee('Riwayat Produk yang Pernah Dibeli')
            ->assertSee('Log Pembelian Terbaru')
            ->assertSee('Kopi M21 Signature')
            ->assertSee('Biskuit Nonaktif Lama')
            ->assertSee('Nonaktif')
            ->assertDontSee('M21-HIST-CANC');

        $this->actingAs($admin)
            ->get(route('admin.stores.show', ['store' => $store, 'period' => '30d']))
            ->assertOk()
            ->assertSee('Kopi M21 Signature')
            ->assertDontSee('Biskuit Nonaktif Lama');
    }
}
