<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminWebDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::create([
            'username' => 'admin',
            'name' => 'Admin M21',
            'password' => 'admin123',
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    private function createSales(string $username = 'sales1', string $name = 'Budi Sales'): User
    {
        return User::create([
            'username' => $username,
            'name' => $name,
            'password' => 'sales123',
            'role' => 'sales',
            'status' => 'active',
        ]);
    }

    public function test_guest_is_redirected_and_sales_cannot_login_to_admin_web(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('M21 Admin Panel')
            ->assertSee('data-theme-toggle', false)
            ->assertSee('m21_theme', false);

        $this->createSales();

        $this->post('/admin/login', [
            'username' => 'sales1',
            'password' => 'sales123',
        ])->assertRedirect();

        $this->assertGuest();
    }

    public function test_admin_can_manage_products_and_changes_sync_to_mobile_api(): void
    {
        $admin = $this->createAdmin();
        $sales = $this->createSales();

        $this->post('/admin/login', [
            'username' => 'admin',
            'password' => 'admin123',
        ])->assertRedirect('/admin');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Ringkasan Operasional')
            ->assertSee('data-theme-toggle', false)
            ->assertSee('m21_theme', false);

        // Buat produk baru dengan format titik ribuan
        $this->post('/admin/products', [
            'product_name' => 'Kopi Arabika M21 Premium',
            'description' => '1 box isi 4 pack',
            'price_pack' => '145.000',
            'price_box' => '540.000',
            'is_active' => '1',
        ])->assertRedirect('/admin/products');

        $product = Product::where('product_name', 'Kopi Arabika M21 Premium')->firstOrFail();
        $this->assertEquals(145000.0, $product->price_pack);
        $this->assertEquals(540000.0, $product->price_box);
        $this->assertTrue($product->is_active);

        // Pastikan produk langsung muncul di API mobile sales
        Sanctum::actingAs($sales);
        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment([
                'product_name' => 'Kopi Arabika M21 Premium',
                'price_pack' => 145000,
                'price_box' => 540000,
            ]);

        // Nonaktifkan produk melalui admin web
        $this->actingAs($admin)
            ->post('/admin/products/' . $product->id . '/toggle-active')
            ->assertRedirect();

        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_admin_can_apply_discount_record_payment_and_guard_cancellation(): void
    {
        $admin = $this->createAdmin();
        $sales = $this->createSales();

        $store = Store::create([
            'user_id' => $sales->id,
            'store_name' => 'Toko Berkah',
            'owner_name' => 'Pak Ahmad',
            'phone_number' => '081234567899',
            'address' => 'Jl. Malioboro No. 10',
            'latitude' => -7.7928,
            'longitude' => 110.3658,
        ]);

        $product = Product::create([
            'product_name' => 'Kopi M21',
            'price_pcs' => 0,
            'price_pack' => 100000,
            'price_box' => 500000,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'M21-20261219-ADM01',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 1000000,
            'order_status' => 'approved',
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'unit' => 'box',
            'quantity' => 2,
            'unit_price' => 500000,
            'is_discount_requested' => true,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'subtotal' => 1000000,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'tempo',
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'due_date' => now()->addDays(14)->toDateString(),
        ]);

        $this->actingAs($admin);
        $this->get('/admin/orders')->assertOk()->assertSee('M21-20261219-ADM01');
        $this->get('/admin/orders/' . $order->id)->assertOk()->assertSee('Diminta Diskon oleh Sales');

        // Terapkan diskon 10% -> subtotal jadi 900.000
        $this->post('/admin/orders/' . $order->id . '/items/' . $item->id . '/discount', [
            'discount_percentage' => 10,
        ])->assertRedirect();

        $this->assertEquals(900000.0, $order->fresh()->total_amount);
        $this->assertEquals(100000.0, $item->fresh()->discount_amount);

        // Catat cicilan Rp 400.000
        $this->post('/admin/orders/' . $order->id . '/payments/record', [
            'paid_amount' => '400.000',
            'settlement_method' => 'transfer',
            'settlement_note' => 'Mutasi tahap 1',
        ])->assertRedirect();

        $payment = $order->payment->fresh();
        $this->assertEquals('pending', $payment->payment_status);
        $this->assertEquals(400000.0, $payment->paid_amount);

        // Pesanan yang sudah dicicil tidak boleh dibatalkan
        $this->post('/admin/orders/' . $order->id . '/status', [
            'order_status' => 'cancelled',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertEquals('approved', $order->fresh()->order_status);

        // Lunasi sisa Rp 500.000
        $this->post('/admin/orders/' . $order->id . '/payments/record', [
            'paid_amount' => '500.000',
            'settlement_method' => 'cash',
        ])->assertRedirect();

        $payment = $order->payment->fresh();
        $this->assertEquals('paid', $payment->payment_status);
        $this->assertEquals(900000.0, $payment->paid_amount);

        // Perbarui status proses menjadi completed
        $this->post('/admin/orders/' . $order->id . '/status', [
            'order_status' => 'completed',
        ])->assertRedirect();
        $this->assertEquals('completed', $order->fresh()->order_status);
    }

    public function test_admin_can_reassign_store_and_manage_sales_users(): void
    {
        $admin = $this->createAdmin();
        $sales1 = $this->createSales('sales1', 'Budi');
        $sales2 = $this->createSales('sales2', 'Doni');

        $store = Store::create([
            'user_id' => $sales1->id,
            'store_name' => 'Warung Pojok',
            'owner_name' => 'Pak Joko',
            'phone_number' => '081300001111',
            'address' => 'Jl. Kaliurang KM 7',
            'latitude' => -7.7478,
            'longitude' => 110.3881,
        ]);

        $this->actingAs($admin);

        $this->get('/admin/stores')->assertOk()->assertSee('Warung Pojok');
        $this->put('/admin/stores/' . $store->id, [
            'user_id' => $sales2->id,
            'store_name' => 'Warung Pojok Baru',
            'owner_name' => 'Pak Joko',
            'phone_number' => '081300001111',
            'address' => 'Jl. Kaliurang KM 7, Sleman',
            'latitude' => -7.7478,
            'longitude' => 110.3881,
        ])->assertRedirect('/admin/stores');

        $this->assertEquals($sales2->id, $store->fresh()->user_id);
        $this->assertEquals('Warung Pojok Baru', $store->fresh()->store_name);

        // Tambah akun sales baru
        $this->post('/admin/users', [
            'name' => 'Raka Pratama',
            'username' => 'sales3',
            'role' => 'sales',
            'status' => 'active',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect('/admin/users');

        $this->assertDatabaseHas('users', [
            'username' => 'sales3',
            'role' => 'sales',
            'status' => 'active',
        ]);

        // Admin tidak boleh menonaktifkan akun dirinya sendiri
        $this->put('/admin/users/' . $admin->id, [
            'name' => 'Admin M21',
            'username' => 'admin',
            'role' => 'admin',
            'status' => 'inactive',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertEquals('active', $admin->fresh()->status);
    }

    public function test_box_only_product_can_be_managed_and_guards_zero_pack_order(): void
    {
        $admin = $this->createAdmin();
        $sales = $this->createSales('sales_box', 'Budi Box');

        $store = Store::create([
            'user_id' => $sales->id,
            'store_name' => 'Toko Box Uji',
            'owner_name' => 'Pak Andi',
            'phone_number' => '081399990001',
            'address' => 'Jl. Solo KM 5',
            'latitude' => -7.7828,
            'longitude' => 110.4081,
        ]);

        $this->actingAs($admin);

        // Admin dapat membuat produk khusus satuan Box (price_pack kosong)
        $this->post('/admin/products', [
            'product_name' => 'JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR',
            'description' => 'Kode: JGJ-JRLO | Principle: JOOY NORI RUMPUT LAUT | Kategori: FOOD',
            'price_pack' => '',
            'price_box' => '105.000',
            'is_active' => '1',
        ])->assertRedirect('/admin/products');

        $product = Product::where('product_name', 'JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR')->firstOrFail();
        $this->assertEquals(0.0, $product->price_pack);
        $this->assertEquals(105000.0, $product->price_box);

        // API menolak pesanan satuan pack bila price_pack = 0
        Sanctum::actingAs($sales);
        $this->postJson('/api/orders', [
            'store_id' => $store->id,
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => $product->id, 'unit' => 'pack', 'quantity' => 1],
            ],
        ])->assertStatus(422);

        // API menerima pesanan satuan box dengan harga Rp 105.000
        $this->postJson('/api/orders', [
            'store_id' => $store->id,
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => $product->id, 'unit' => 'box', 'quantity' => 2],
            ],
        ])->assertStatus(201);
        $this->assertDatabaseHas('orders', [
            'store_id' => $store->id,
            'total_amount' => 210000,
        ]);

        // Admin menyimpan Limit Harga & Isi Kemasan -> tampil di Web Admin, tidak bocor ke API sales
        $this->actingAs($admin);
        $this->put('/admin/products/' . $product->id, [
            'product_name' => 'ARUM MANIS ARBIE E1000',
            'description' => 'Kode: JGJ-AMA | Isi: 10 Pack / 100 PCS',
            'packs_per_box' => 10,
            'pcs_per_box' => 100,
            'pcs_unit_label' => 'PCS',
            'price_pack' => '7.950',
            'limit_price_pack' => '7.700',
            'price_box' => '79.500',
            'limit_price_box' => '77.000',
            'is_active' => '1',
        ])->assertRedirect('/admin/products');

        $this->get('/admin/products')
            ->assertOk()
            ->assertSee('Limit Rp 7.700')
            ->assertSee('Limit Rp 77.000');

        $order = Order::where('store_id', $store->id)->firstOrFail();
        $this->get('/admin/orders/' . $order->id)
            ->assertOk()
            ->assertSee('Limit: Rp 77.000/BOX');

        Sanctum::actingAs($sales);
        $apiResp = $this->getJson('/api/products')->assertOk();
        $apiResp->assertJsonMissingPath('data.0.limit_price_box');
        $apiResp->assertJsonMissingPath('data.0.limit_price_pack');
    }

    public function test_admin_product_search_suggests_exact_and_fuzzy_matches(): void
    {
        $admin = $this->createAdmin();

        Product::create([
            'product_name' => 'SPICY JOY BOOMBA BITES E1000',
            'description' => 'Kode: JGJ-SJBB | Principle: CV. WAKAKA RASA CERIA',
            'price_pcs' => 0,
            'price_pack' => 9000,
            'price_box' => 180000,
            'is_active' => true,
        ]);

        Product::create([
            'product_name' => 'JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR',
            'description' => 'Kode: JGJ-JRLO | Principle: JOOY NORI RUMPUT LAUT',
            'price_pcs' => 0,
            'price_pack' => 0,
            'price_box' => 105000,
            'is_active' => true,
        ]);

        $this->actingAs($admin);

        // Ketik "joy" -> muncul exact (SPICY JOY) sekaligus fuzzy/mirip (JOOYNORI)
        $res = $this->getJson('/admin/products/suggest?q=joy')->assertOk();
        $res->assertJsonFragment([
            'product_name' => 'SPICY JOY BOOMBA BITES E1000',
            'match_type' => 'exact',
        ]);
        $res->assertJsonFragment([
            'product_name' => 'JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR',
            'match_type' => 'fuzzy',
        ]);

        // Jika langsung Enter dengan typo "joynori", halaman kosong menampilkan "Mungkin maksud Anda"
        $this->get('/admin/products?q=joynori')
            ->assertOk()
            ->assertSee('Mungkin maksud Anda:')
            ->assertSee('JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR');
    }

    public function test_trial_catalog_seeder_populates_accounts_and_147_products_idempotently(): void
    {
        // Simulasikan kondisi tabel baru terisi sebagian + ada baris duplikat (race condition)
        Product::create([
            'product_name' => 'JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR',
            'description' => 'Custom Admin Edit',
            'price_pcs' => 0,
            'price_pack' => 0,
            'price_box' => 105000,
            'is_active' => true,
        ]);

        $this->seed(\Database\Seeders\TrialCatalogSeeder::class);

        $this->assertDatabaseHas('users', ['username' => 'admin', 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['username' => 'sales1', 'role' => 'sales']);
        $this->assertEquals(147, Product::count());
        $this->assertEquals(145, Product::where('is_active', true)->count());
        $this->assertEquals(64, Product::where('price_pack', '>', 0)->count());
        $this->assertDatabaseHas('products', [
            'product_name' => 'JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR',
            'description' => 'Custom Admin Edit',
        ]);

        // Jalankan ulang -> tetap 147 tanpa duplikat
        $this->seed(\Database\Seeders\TrialCatalogSeeder::class);
        $this->assertEquals(147, Product::count());

        // Pastikan kolom terstruktur (sku, principle, category) terisi dan description bersih dari string pipa lama
        $ama = Product::where('sku', 'JGJ-AMA')->firstOrFail();
        $this->assertEquals('ARUM MANIS ARIANA', $ama->principle);
        $this->assertEquals('FOOD', $ama->category);
        $this->assertEquals(10, $ama->packs_per_box);
        $this->assertEquals(100, $ama->pcs_per_box);
        $this->assertNull($ama->description);

        // Admin dapat memfilter berdasarkan principle, kategori, dan satuan (Pack & Box vs Khusus Box)
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $this->get('/admin/products?principle=' . urlencode('ARUM MANIS ARIANA'))
            ->assertOk()
            ->assertSee('ARUM MANIS ARBIE E1000')
            ->assertSee('JGJ-AMA')
            ->assertSee('10 Pack')
            ->assertDontSee('KIKOYA BARBEQUE');

        $this->get('/admin/products?unit=pack_box')
            ->assertOk()
            ->assertSee('Satuan: Pack &amp; Box', false);

        $this->get('/admin/products?unit=box_only')
            ->assertOk()
            ->assertSee('Satuan: Khusus Box', false);

        // API mobile mengembalikan metadata terstruktur tanpa membocorkan limit harga
        $sales = $this->createSales('sales_meta', 'Sales Meta');
        Sanctum::actingAs($sales);
        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment([
                'sku' => 'JGJ-AMA',
                'principle' => 'ARUM MANIS ARIANA',
                'category' => 'FOOD',
                'packaging_summary' => '10 Pack / 100 PCS',
            ])
            ->assertJsonMissingPath('data.0.limit_price_box');
    }
}
