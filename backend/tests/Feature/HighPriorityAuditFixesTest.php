<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HighPriorityAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $username = 'ADMIN_TEST'): User
    {
        return User::create([
            'name' => 'Admin Audit',
            'username' => $username,
            'password' => 'SecretPass123!',
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    private function createSales(string $username = 'ALBERTO_TEST'): User
    {
        return User::create([
            'name' => 'Alberto Audit',
            'username' => $username,
            'password' => 'SecretPass123!',
            'role' => 'sales',
            'status' => 'active',
        ]);
    }

    public function test_case_insensitive_login_and_unique_username_validation(): void
    {
        $admin = $this->createAdmin('ADMIN_UPPER');
        $this->createSales('ALBERTO_UPPER');

        // API login dengan huruf kecil tetap berhasil
        $this->postJson('/api/login', [
            'username' => 'alberto_upper',
            'password' => 'SecretPass123!',
        ])->assertOk()
            ->assertJsonPath('user.username', 'ALBERTO_UPPER');

        // Web Admin login dengan huruf kecil & spasi tetap berhasil
        $this->post('/admin/login', [
            'username' => '  admin_upper  ',
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);

        // Tidak boleh membuat username duplikat beda kapitalisasi
        $this->actingAs($admin)
            ->post('/admin/users', [
                'name' => 'Duplikat Alberto',
                'username' => 'alberto_upper',
                'role' => 'sales',
                'status' => 'active',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])->assertSessionHasErrors('username');
    }

    public function test_deactivating_or_changing_password_revokes_active_sanctum_tokens(): void
    {
        $admin = $this->createAdmin('admin_rev');
        $sales = $this->createSales('sales_rev');

        $token = $sales->createToken('device_1')->plainTextToken;
        $this->assertSame(1, $sales->tokens()->count());

        // Nonaktifkan akun sales -> semua token dicabut
        $this->actingAs($admin)
            ->put('/admin/users/' . $sales->id, [
                'name' => $sales->name,
                'username' => $sales->username,
                'role' => 'sales',
                'status' => 'inactive',
            ])->assertRedirect(route('admin.users.index'));

        $this->assertSame(0, $sales->fresh()->tokens()->count());

        // Aktifkan lagi, buat token baru, lalu ganti password -> token ikut dicabut
        $sales->update(['status' => 'active']);
        $sales->createToken('device_2');
        $this->assertSame(1, $sales->tokens()->count());

        $this->actingAs($admin)
            ->put('/admin/users/' . $sales->id, [
                'name' => $sales->name,
                'username' => $sales->username,
                'role' => 'sales',
                'status' => 'active',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])->assertRedirect(route('admin.users.index'));

        $this->assertSame(0, $sales->fresh()->tokens()->count());
        $this->assertNotEmpty($token);
    }

    public function test_overdue_and_due_date_evaluate_using_wib_while_db_stays_utc(): void
    {
        $sales = $this->createSales('sales_tz');
        $store = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0006099',
            'store_name' => 'Toko WIB',
            'owner_name' => 'Pak WIB',
            'phone_number' => '081234566099',
            'address' => 'Jl. Kaliurang KM 9',
            'latitude' => -7.73,
            'longitude' => 110.39,
        ]);

        // Penyimpanan DB tetap UTC agar timestamp historis tidak bergeser -7 jam
        $this->assertSame('UTC', config('app.timezone'));

        // Jatuh tempo hari ini (WIB) belum overdue, kemarin (WIB) sudah overdue
        $todayOrder = Order::create([
            'order_number' => 'M21-TZ-TODAY',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 100000,
            'order_status' => 'approved',
        ]);
        Payment::create([
            'order_id' => $todayOrder->id,
            'payment_method' => 'tempo',
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'due_date' => now('Asia/Jakarta')->toDateString(),
        ]);

        $yesterdayOrder = Order::create([
            'order_number' => 'M21-TZ-YEST',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 100000,
            'order_status' => 'approved',
        ]);
        Payment::create([
            'order_id' => $yesterdayOrder->id,
            'payment_method' => 'tempo',
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'due_date' => now('Asia/Jakarta')->subDay()->toDateString(),
        ]);

        $this->assertFalse($todayOrder->fresh('payment')->isOverdue());
        $this->assertTrue($yesterdayOrder->fresh('payment')->isOverdue());
    }

    public function test_tempo_order_on_overdue_store_returns_warning_and_logs_note(): void
    {
        $sales = $this->createSales('sales_ovd');
        $store = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0006001',
            'store_name' => 'Toko Menunggak',
            'owner_name' => 'Pak Joko',
            'phone_number' => '081234566001',
            'address' => 'Jl. Bantul KM 5',
            'latitude' => -7.82,
            'longitude' => 110.35,
        ]);
        $product = Product::create([
            'product_name' => 'Produk Tempo',
            'price_pcs' => 0,
            'price_pack' => 100000,
            'price_box' => 400000,
            'is_active' => true,
        ]);

        $oldOrder = Order::create([
            'order_number' => 'M21-OLD-OVD',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 300000,
            'order_status' => 'approved',
        ]);
        Payment::create([
            'order_id' => $oldOrder->id,
            'payment_method' => 'tempo',
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'due_date' => now('Asia/Jakarta')->subDays(5)->toDateString(),
        ]);

        Sanctum::actingAs($sales);
        $res = $this->postJson('/api/orders', [
            'store_id' => $store->id,
            'payment_method' => 'tempo',
            'items' => [
                ['product_id' => $product->id, 'unit' => 'pack', 'quantity' => 2],
            ],
        ])->assertCreated()
            ->assertJsonPath('has_overdue_warning', true)
            ->assertJsonPath('overdue_count', 1)
            ->assertJsonPath('overdue_amount', 300000);

        $newOrder = Order::findOrFail($res->json('order_id'));
        $this->assertStringContainsString('PERINGATAN OVERDUE', (string) $newOrder->notes);
    }

    public function test_api_orders_exposes_unified_po_value_matching_admin_financial_returns(): void
    {
        $admin = $this->createAdmin('admin_po');
        $sales = $this->createSales('sales_po');
        $store = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0006002',
            'store_name' => 'Toko PO Sinkron',
            'owner_name' => 'Bu Wati',
            'phone_number' => '081234566002',
            'address' => 'Jl. Wonosari KM 4',
            'latitude' => -7.83,
            'longitude' => 110.42,
        ]);
        $product = Product::create([
            'product_name' => 'Produk PO',
            'price_pcs' => 0,
            'price_pack' => 100000,
            'price_box' => 400000,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'M21-PO-001',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 500000,
            'order_status' => 'approved',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'unit' => 'pack',
            'quantity' => 5,
            'unit_price' => 100000,
            'is_discount_requested' => false,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'subtotal' => 500000,
        ]);
        Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'paid_amount' => 500000,
        ]);

        // Retur refund_cash Rp 100.000 disetujui -> po_value harus Rp 400.000 (bukan Rp 500.000!)
        OrderReturn::create([
            'return_number' => 'RET-PO-001',
            'order_id' => $order->id,
            'store_id' => $store->id,
            'user_id' => $sales->id,
            'return_type' => 'delivery',
            'resolution' => 'refund_cash',
            'status' => 'approved',
            'total_return_amount' => 100000,
            'reason' => 'Refund tunai',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($sales);
        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('data.0.total_amount', 500000)
            ->assertJsonPath('data.0.approved_financial_return_total', 100000)
            ->assertJsonPath('data.0.po_value', 400000);
    }

    public function test_cancel_order_rejects_double_cancel(): void
    {
        $sales = $this->createSales('sales_can');
        $store = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0006003',
            'store_name' => 'Toko Batal',
            'owner_name' => 'Pak Hadi',
            'phone_number' => '081234566003',
            'address' => 'Jl. Magelang KM 3',
            'latitude' => -7.76,
            'longitude' => 110.36,
        ]);
        $order = Order::create([
            'order_number' => 'M21-CAN-001',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 200000,
            'order_status' => 'approved',
        ]);
        Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'tempo',
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'due_date' => now('Asia/Jakarta')->addDays(14)->toDateString(),
        ]);

        Sanctum::actingAs($sales);
        $this->postJson('/api/orders/' . $order->id . '/cancel')->assertOk();
        $this->postJson('/api/orders/' . $order->id . '/cancel')->assertStatus(422);
    }
}
