<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderDiscountLog;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderDiscountGuardTest extends TestCase
{
    use RefreshDatabase;

    private function seedFixture(array $productOverrides = [], array $paymentOverrides = []): array
    {
        $admin = User::create([
            'name' => 'Admin C3',
            'username' => 'admin_c3',
            'password' => 'secret123',
            'role' => 'admin',
            'status' => 'active',
        ]);

        $sales = User::create([
            'name' => 'Sales C3',
            'username' => 'sales_c3',
            'password' => 'secret123',
            'role' => 'sales',
            'status' => 'active',
        ]);

        $store = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0007001',
            'store_name' => 'Toko Margin Aman',
            'owner_name' => 'Bu Sari',
            'phone_number' => '081234567701',
            'address' => 'Jl. Parangtritis KM 4',
            'latitude' => -7.8300,
            'longitude' => 110.3650,
        ]);

        $product = Product::create(array_merge([
            'product_name' => 'Kopi Margin M21',
            'price_pcs' => 0,
            'price_pack' => 100000,
            'limit_price_pack' => 90000,
            'price_box' => 500000,
            'limit_price_box' => 450000, // max diskon 10%
            'is_active' => true,
        ], $productOverrides));

        $order = Order::create([
            'order_number' => 'M21-C3-001',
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

        $payment = Payment::create(array_merge([
            'order_id' => $order->id,
            'payment_method' => 'tempo',
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'due_date' => now()->addDays(14)->toDateString(),
        ], $paymentOverrides));

        return [$admin, $sales, $order, $item, $payment, $product];
    }

    public function test_blocks_discount_below_limit_price_and_allows_at_boundary_with_audit_log(): void
    {
        [$admin, , $order, $item] = $this->seedFixture();

        $this->actingAs($admin);

        // Diskon 15% membuat harga bersih Rp 425.000/BOX (< limit Rp 450.000/BOX) -> WAJIB ditolak
        $this->post('/admin/orders/' . $order->id . '/items/' . $item->id . '/discount', [
            'discount_percentage' => 15,
            'reason' => 'Nego toko',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertEquals(0.0, (float) $item->fresh()->discount_percentage);
        $this->assertEquals(1000000.0, (float) $order->fresh()->total_amount);
        $this->assertSame(0, OrderDiscountLog::count());

        // Diskon tepat 10% membuat harga bersih Rp 450.000/BOX (== limit) -> diizinkan & tercatat audit log
        $this->post('/admin/orders/' . $order->id . '/items/' . $item->id . '/discount', [
            'discount_percentage' => 10,
            'reason' => 'Promo repeat order',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertEquals(10.0, (float) $item->fresh()->discount_percentage);
        $this->assertEquals(900000.0, (float) $order->fresh()->total_amount);
        $this->assertSame(1, OrderDiscountLog::count());

        $log = OrderDiscountLog::firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertEquals(0.0, $log->old_discount_percentage);
        $this->assertEquals(10.0, $log->new_discount_percentage);
        $this->assertEquals(1000000.0, $log->old_order_total);
        $this->assertEquals(900000.0, $log->new_order_total);
        $this->assertEquals(450000.0, $log->limit_price);
        $this->assertSame('Promo repeat order', $log->reason);

        // Simpan ulang angka yang sama tidak membuat duplikat audit log
        $this->post('/admin/orders/' . $order->id . '/items/' . $item->id . '/discount', [
            'discount_percentage' => 10,
        ])->assertRedirect();
        $this->assertSame(1, OrderDiscountLog::count());

        // Halaman detail menampilkan riwayat perubahan diskon
        $this->get('/admin/orders/' . $order->id)
            ->assertOk()
            ->assertSee('Riwayat Perubahan Diskon')
            ->assertSee('Promo repeat order');
    }

    public function test_preserves_paid_amount_and_flags_overpayment_when_discount_lowers_paid_order(): void
    {
        [$admin, , $order, $item, $payment] = $this->seedFixture([], [
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'paid_amount' => 1000000,
        ]);

        $this->actingAs($admin);

        // Beri diskon 10% pada nota yang sudah terbayar Rp 1.000.000 -> net Rp 900.000, kelebihan bayar Rp 100.000
        $this->post('/admin/orders/' . $order->id . '/items/' . $item->id . '/discount', [
            'discount_percentage' => 10,
            'reason' => 'Koreksi kesepakatan harga',
        ])->assertRedirect()->assertSessionHas('warning');

        // paid_amount ASLI TIDAK boleh ditimpa turun!
        $payment->refresh();
        $this->assertEquals(1000000.0, (float) $payment->paid_amount);
        $this->assertSame('paid', $payment->payment_status);

        $freshOrder = $order->fresh('payment');
        $this->assertEquals(900000.0, $freshOrder->netAmount());
        $this->assertEquals(100000.0, $freshOrder->overpaymentAmount());

        $log = OrderDiscountLog::firstOrFail();
        $this->assertEquals(100000.0, $log->overpayment_amount);

        $this->get('/admin/orders/' . $order->id)
            ->assertOk()
            ->assertSee('Kelebihan Bayar')
            ->assertSee('Rp 100.000');
    }

    public function test_blocks_discount_that_drops_total_below_approved_return_deduction(): void
    {
        [$admin, $sales, $order, $item] = $this->seedFixture([
            'limit_price_box' => null, // tanpa batas harga agar menguji guard retur
        ]);

        OrderReturn::create([
            'return_number' => 'RET-C3-001',
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'user_id' => $sales->id,
            'return_type' => 'billing',
            'resolution' => 'deduct_bill',
            'status' => 'approved',
            'total_return_amount' => 400000,
            'reason' => 'Selisih nota',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($admin);

        // Diskon 70% membuat total baru Rp 300.000 (< potongan retur Rp 400.000) -> ditolak
        $this->post('/admin/orders/' . $order->id . '/items/' . $item->id . '/discount', [
            'discount_percentage' => 70,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertEquals(0.0, (float) $item->fresh()->discount_percentage);
        $this->assertSame(0, OrderDiscountLog::count());
    }
}
