<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderPoAccumulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_orders_shows_po_accumulation_and_filters_by_execution_date(): void
    {
        $admin = User::create([
            'username' => 'admin',
            'name' => 'Admin M21',
            'password' => 'admin123',
            'role' => 'admin',
            'status' => 'active',
        ]);
        $sales = User::create([
            'username' => 'andriana',
            'name' => 'ANDRIANA YULIASTUTI',
            'password' => 'andriana123',
            'role' => 'sales',
            'status' => 'active',
        ]);
        $store = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-000747',
            'store_name' => 'PUSPO TOKO',
            'owner_name' => 'PUSPO TOKO',
            'phone_number' => null,
            'address' => 'Baciro',
            'latitude' => -7.7892,
            'longitude' => 110.3910,
            'visit_schedule' => 'SELASA 13',
        ]);

        $todayJakarta = Carbon::now('Asia/Jakarta');
        $yesterdayJakarta = $todayJakarta->copy()->subDay();

        // Today: 500k active + 250k cancelled -> value PO = 500.000
        $ordTodayActive = Order::create([
            'order_number' => 'M21-TODAY-01',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 500000,
            'order_status' => 'approved',
        ]);
        $ordTodayActive->forceFill([
            'created_at' => $todayJakarta->copy()->setTime(10, 0)->utc(),
            'updated_at' => $todayJakarta->copy()->setTime(10, 0)->utc(),
        ])->save();
        Payment::create([
            'order_id' => $ordTodayActive->id,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'paid_amount' => 500000,
        ]);

        $ordTodayCancelled = Order::create([
            'order_number' => 'M21-TODAY-CANC',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 250000,
            'order_status' => 'cancelled',
        ]);
        $ordTodayCancelled->forceFill([
            'created_at' => $todayJakarta->copy()->setTime(11, 0)->utc(),
            'updated_at' => $todayJakarta->copy()->setTime(11, 0)->utc(),
        ])->save();

        // Yesterday: 1.200.000 active
        $ordYesterday = Order::create([
            'order_number' => 'M21-YEST-01',
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => 1200000,
            'order_status' => 'approved',
        ]);
        $ordYesterday->forceFill([
            'created_at' => $yesterdayJakarta->copy()->setTime(15, 0)->utc(),
            'updated_at' => $yesterdayJakarta->copy()->setTime(15, 0)->utc(),
        ])->save();
        Payment::create([
            'order_id' => $ordYesterday->id,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'paid_amount' => 1200000,
        ]);

        // 1. Default view shows PO Hari Ini = Rp 500.000 & both orders visible
        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Rp 500.000')
            ->assertSee('M21-TODAY-01')
            ->assertSee('M21-YEST-01');

        // 2. Date filter = Yesterday shows strictly yesterday's PO (Rp 1.200.000)
        $this->actingAs($admin)
            ->get(route('admin.orders.index', ['date' => $yesterdayJakarta->toDateString()]))
            ->assertOk()
            ->assertSee('Rp 1.200.000')
            ->assertSee('M21-YEST-01')
            ->assertDontSee('M21-TODAY-01');
    }

    public function test_sales_can_submit_order_with_notes_and_admin_sees_and_searches_it(): void
    {
        $admin = User::create([
            'username' => 'admin_note',
            'name' => 'Admin M21',
            'password' => 'admin123',
            'role' => 'admin',
            'status' => 'active',
        ]);
        $sales = User::create([
            'username' => 'emi_note',
            'name' => 'EMI WIDIYATI',
            'password' => 'emi123',
            'role' => 'sales',
            'status' => 'active',
        ]);
        $store = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-000800',
            'store_name' => 'Toko Catatan Pagi',
            'owner_name' => 'Pak Joko',
            'phone_number' => null,
            'address' => 'Jl. Solo KM 6',
            'latitude' => -7.78,
            'longitude' => 110.40,
        ]);
        $product = \App\Models\Product::create([
            'product_name' => 'Wafer Note Test',
            'price_pcs' => 0,
            'price_pack' => 100000,
            'price_box' => 380000,
            'is_active' => true,
        ]);

        \Laravel\Sanctum\Sanctum::actingAs($sales);
        $res = $this->postJson('/api/orders', [
            'store_id' => $store->id,
            'payment_method' => 'cash',
            'notes' => '  Toko tutup jam 14.00, titip ke karyawan depan  ',
            'items' => [
                ['product_id' => $product->id, 'unit' => 'pack', 'quantity' => 2],
            ],
        ]);
        $res->assertCreated();
        $orderId = (int) $res->json('order_id');

        $order = Order::findOrFail($orderId);
        $this->assertSame('Toko tutup jam 14.00, titip ke karyawan depan', $order->notes);

        $this->actingAs($admin)
            ->get(route('admin.orders.index', ['q' => 'tutup jam 14']))
            ->assertOk()
            ->assertSee('Ada Catatan')
            ->assertSee('Toko tutup jam 14.00');

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Toko tutup jam 14.00, titip ke karyawan depan');
    }
}
