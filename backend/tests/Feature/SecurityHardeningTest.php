<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $username, string $role = 'sales'): User
    {
        return User::create([
            'username' => $username,
            'name' => ucfirst($username),
            'password' => 'strongpass123',
            'role' => $role,
            'status' => 'active',
        ]);
    }

    public function test_security_headers_and_minimal_health_endpoint(): void
    {
        $web = $this->get('/admin/login')->assertOk();
        $web->assertHeader('X-Frame-Options', 'DENY');
        $web->assertHeader('X-Content-Type-Options', 'nosniff');
        $web->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $web->assertHeader('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $web->headers->get('Content-Security-Policy'));

        $health = $this->getJson('/api/health')->assertOk();
        $health->assertExactJson(['ok' => true]);
        $health->assertHeader('X-Frame-Options', 'DENY');
        $health->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_sanctum_expiration_is_configured(): void
    {
        $this->assertGreaterThan(0, (int) config('sanctum.expiration'));
        $this->assertLessThanOrEqual(43200, (int) config('sanctum.expiration'));
    }

    public function test_login_endpoints_are_rate_limited(): void
    {
        $this->createUser('sales_rl', 'sales');
        $this->createUser('admin_rl', 'admin');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'username' => 'sales_rl',
                'password' => 'wrongpass',
            ])->assertStatus(401);
        }

        $this->postJson('/api/login', [
            'username' => 'sales_rl',
            'password' => 'wrongpass',
        ])->assertStatus(429);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', [
                'username' => 'admin_rl',
                'password' => 'wrongpass',
            ])->assertRedirect();
        }

        $this->post('/admin/login', [
            'username' => 'admin_rl',
            'password' => 'wrongpass',
        ])->assertStatus(429)->assertSee('Terlalu banyak percobaan login');
    }

    public function test_store_phone_is_masked_for_other_sales_reps(): void
    {
        $sales1 = $this->createUser('sales_one', 'sales');
        $sales2 = $this->createUser('sales_two', 'sales');
        $admin = $this->createUser('admin_view', 'admin');

        $store = Store::create([
            'user_id' => $sales1->id,
            'store_name' => 'Toko Rahasia',
            'owner_name' => 'Pak Budi',
            'phone_number' => '081234567890',
            'address' => 'Jl. Malioboro No. 1',
            'latitude' => -7.7928,
            'longitude' => 110.3658,
        ]);

        // Rekan sales lain melihat nomor HP tersamarkan
        Sanctum::actingAs($sales2);
        $listOther = $this->getJson('/api/stores')->assertOk();
        $this->assertEquals('0812****7890', $listOther->json('data.0.phone_number'));

        $detailOther = $this->getJson('/api/stores/' . $store->id)->assertOk();
        $this->assertEquals('0812****7890', $detailOther->json('data.phone_number'));

        // Pemilik toko & admin tetap melihat nomor HP penuh
        Sanctum::actingAs($sales1);
        $this->assertEquals('081234567890', $this->getJson('/api/stores/' . $store->id)->json('data.phone_number'));

        Sanctum::actingAs($admin);
        $this->assertEquals('081234567890', $this->getJson('/api/stores/' . $store->id)->json('data.phone_number'));
    }

    public function test_order_and_visit_strict_validations_block_abuse(): void
    {
        $sales1 = $this->createUser('sales_a', 'sales');
        $sales2 = $this->createUser('sales_b', 'sales');

        $store1 = Store::create([
            'user_id' => $sales1->id,
            'store_name' => 'Toko A',
            'owner_name' => 'Owner A',
            'phone_number' => '081111111111',
            'address' => 'Jl. A',
            'latitude' => -7.7928,
            'longitude' => 110.3658,
        ]);

        $store2 = Store::create([
            'user_id' => $sales2->id,
            'store_name' => 'Toko B',
            'owner_name' => 'Owner B',
            'phone_number' => '082222222222',
            'address' => 'Jl. B',
            'latitude' => -7.7928,
            'longitude' => 110.3658,
        ]);

        $inactiveProduct = Product::create([
            'product_name' => 'Produk Nonaktif',
            'price_pcs' => 0,
            'price_pack' => 10000,
            'price_box' => 100000,
            'is_active' => false,
        ]);

        $activeProduct = Product::create([
            'product_name' => 'Produk Aktif',
            'price_pcs' => 0,
            'price_pack' => 10000,
            'price_box' => 100000,
            'is_active' => true,
        ]);

        $foreignVisit = Visit::create([
            'user_id' => $sales2->id,
            'store_id' => $store2->id,
            'checkin_latitude' => -7.7928,
            'checkin_longitude' => 110.3658,
            'distance_meters' => 5,
            'status' => 'valid',
            'checkin_time' => now(),
        ]);

        Sanctum::actingAs($sales1);

        // Koordinat GPS di luar rentang ditolak
        $this->postJson('/api/visits/check-in', [
            'store_id' => $store1->id,
            'checkin_latitude' => 200,
            'checkin_longitude' => 110.3658,
        ])->assertStatus(422);

        // Produk nonaktif ditolak saat buat pesanan
        $this->postJson('/api/orders', [
            'store_id' => $store1->id,
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => $inactiveProduct->id, 'unit' => 'box', 'quantity' => 1],
            ],
        ])->assertStatus(422);

        // visit_id milik toko/sales lain ditolak
        $this->postJson('/api/orders', [
            'store_id' => $store1->id,
            'visit_id' => $foreignVisit->id,
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => $activeProduct->id, 'unit' => 'box', 'quantity' => 1],
            ],
        ])->assertStatus(422);
    }

    public function test_admin_new_user_requires_minimum_8_char_password(): void
    {
        $admin = $this->createUser('admin_pw', 'admin');
        $this->actingAs($admin);

        $this->post('/admin/users', [
            'name' => 'Sales Baru',
            'username' => 'sales_short',
            'role' => 'sales',
            'status' => 'active',
            'password' => '123456',
            'password_confirmation' => '123456',
        ])->assertSessionHasErrors('password');
    }

    public function test_store_registration_supports_base64_data_uri_and_returns_valid_url(): void
    {
        $sales = $this->createUser('sales_img', 'sales');
        Sanctum::actingAs($sales);

        $longDataUri = 'data:image/jpeg;base64,' . str_repeat('A', 600);
        $store = Store::create([
            'user_id' => $sales->id,
            'store_name' => 'Toko Foto Panjang',
            'owner_name' => 'Pak Foto',
            'phone_number' => '081299998888',
            'address' => 'Jl. Sudirman No. 10',
            'latitude' => -7.7928,
            'longitude' => 110.3658,
            'store_image_url' => $longDataUri,
        ]);

        $res = $this->getJson('/api/stores/' . $store->id)->assertOk();
        $this->assertEquals($longDataUri, $res->json('data.store_image_url'));
    }
}
