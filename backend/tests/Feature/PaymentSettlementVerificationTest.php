<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentSettlement;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentSettlementVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function seedFixture(): array
    {
        $admin = User::create([
            'name' => 'Admin Test',
            'username' => 'admin_c2',
            'password' => 'secret123',
            'role' => 'admin',
            'status' => 'active',
        ]);

        $sales = User::create([
            'name' => 'Sales C2',
            'username' => 'sales_c2',
            'password' => 'secret123',
            'role' => 'sales',
            'status' => 'active',
        ]);

        $store = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0008001',
            'store_name' => 'Toko Uji Verifikasi',
            'owner_name' => 'Pak Budi',
            'phone_number' => '081234567801',
            'address' => 'Jl. Kaliurang KM 6',
            'latitude' => -7.7500,
            'longitude' => 110.3800,
        ]);

        $product = Product::create([
            'product_name' => 'Produk C2',
            'price_pcs' => 10000,
            'price_pack' => 100000,
            'price_box' => 400000,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'M21-C2-001',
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

        $payment = Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'tempo',
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'due_date' => now()->subDays(2)->toDateString(),
        ]);

        return [$admin, $sales, $store, $order, $payment];
    }

    public function test_sales_transfer_requires_proof_and_creates_pending_settlement(): void
    {
        [, $sales, , $order, $payment] = $this->seedFixture();

        Sanctum::actingAs($sales);

        // Transfer tanpa foto bukti wajib ditolak (422)
        $this->postJson('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 500000,
            'settlement_method' => 'transfer',
        ])->assertStatus(422)
            ->assertJsonFragment([
                'message' => 'Pembayaran via Transfer BRI wajib melampirkan foto bukti transfer.',
            ]);

        $this->assertSame(0, PaymentSettlement::count());

        // Transfer dengan bukti valid -> HTTP 201 pending, piutang belum berubah!
        $fakePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $proofFile = UploadedFile::fake()->createWithContent('bukti.png', $fakePng);

        $res = $this->post('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 300000,
            'settlement_method' => 'transfer',
            'settlement_note' => 'Transfer tahap 1 dari pemilik toko',
            'proof_of_transfer' => $proofFile,
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('is_fully_paid', false)
            ->assertJsonPath('paid_amount', 0)
            ->assertJsonPath('remaining_amount', 500000)
            ->assertJsonPath('pending_settlement_count', 1)
            ->assertJsonPath('pending_settlement_amount', 300000);

        $settlement = PaymentSettlement::findOrFail($res->json('pending_settlement_id'));
        $this->assertSame('pending', $settlement->status);
        $this->assertSame('transfer', $settlement->method);
        $this->assertNotEmpty($settlement->proof_url);

        $this->assertSame('pending', $payment->fresh()->payment_status);
        $this->assertEquals(0.0, (float) $payment->fresh()->paid_amount);

        // GET /api/orders menampilkan jumlah & nominal pending settlement
        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('data.0.pending_settlement_count', 1)
            ->assertJsonPath('data.0.pending_settlement_amount', 300000);
    }

    public function test_overlapping_claims_and_cancel_while_pending_are_blocked(): void
    {
        [, $sales, , $order] = $this->seedFixture();

        Sanctum::actingAs($sales);

        $this->postJson('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 300000,
            'settlement_method' => 'cash',
        ])->assertCreated();

        // Klaim kedua 250rb melebihi sisa 200rb yang belum diajukan -> ditolak 422
        $this->postJson('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 250000,
            'settlement_method' => 'cash',
        ])->assertStatus(422);

        // Order tidak boleh dibatalkan selama masih ada setoran pending
        $this->postJson('/api/orders/' . $order->id . '/cancel')
            ->assertStatus(422);

        // Klaim kedua 200rb pas dengan sisa yang tersedia -> diterima
        $this->postJson('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 200000,
            'settlement_method' => 'cash',
        ])->assertCreated()
            ->assertJsonPath('pending_settlement_count', 2)
            ->assertJsonPath('pending_settlement_amount', 500000);

        // Klaim ketiga ditolak karena seluruh sisa tagihan sedang menunggu verifikasi Admin
        $this->postJson('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 10000,
            'settlement_method' => 'cash',
        ])->assertStatus(422);
    }

    public function test_admin_can_reject_and_verify_settlements_and_dashboard_shows_queue(): void
    {
        [$admin, $sales, , $order, $payment] = $this->seedFixture();

        Sanctum::actingAs($sales);
        $fakePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $proofFile = UploadedFile::fake()->createWithContent('bukti2.png', $fakePng);

        $firstRes = $this->post('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 500000,
            'settlement_method' => 'transfer',
            'proof_of_transfer' => $proofFile,
        ], ['Accept' => 'application/json'])->assertCreated();

        $firstId = $firstRes->json('pending_settlement_id');

        $this->actingAs($admin);

        // Dashboard dan filter order menampilkan antrean verifikasi setoran
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Verifikasi Setoran Sales');

        $this->get('/admin/orders?filter=settlement_pending')
            ->assertOk()
            ->assertSee('M21-C2-001');

        // Reject tanpa alasan wajib gagal validasi
        $this->post('/admin/orders/' . $order->id . '/settlements/' . $firstId . '/reject', [
            'admin_note' => '',
        ])->assertSessionHasErrors('admin_note');

        // Reject dengan alasan -> status rejected, piutang tetap 0
        $this->post('/admin/orders/' . $order->id . '/settlements/' . $firstId . '/reject', [
            'admin_note' => 'Mutasi rekening belum masuk',
        ])->assertRedirect();

        $this->assertSame('rejected', PaymentSettlement::findOrFail($firstId)->status);
        $this->assertEquals(0.0, (float) $payment->fresh()->paid_amount);
        $this->assertSame('pending', $payment->fresh()->payment_status);

        // Sales mengajukan ulang dengan bukti valid -> Admin verifikasi -> Lunas & proof_url disalin ke payment
        Sanctum::actingAs($sales);
        $proofFile2 = UploadedFile::fake()->createWithContent('bukti3.png', $fakePng);
        $secondRes = $this->post('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 500000,
            'settlement_method' => 'transfer',
            'proof_of_transfer' => $proofFile2,
        ], ['Accept' => 'application/json'])->assertCreated();

        $secondId = $secondRes->json('pending_settlement_id');
        $secondSettlement = PaymentSettlement::findOrFail($secondId);

        $this->actingAs($admin)
            ->post('/admin/orders/' . $order->id . '/settlements/' . $secondId . '/verify', [
                'admin_note' => 'Mutasi BRI cocok',
            ])->assertRedirect();

        $secondSettlement->refresh();
        $payment->refresh();

        $this->assertSame('approved', $secondSettlement->status);
        $this->assertSame($admin->id, $secondSettlement->verified_by);
        $this->assertSame('paid', $payment->payment_status);
        $this->assertEquals(500000.0, (float) $payment->paid_amount);
        $this->assertSame($secondSettlement->proof_url, $payment->proof_of_transfer_url);
    }

    public function test_admin_direct_mark_paid_still_logs_approved_settlement(): void
    {
        [$admin, , , $order, $payment] = $this->seedFixture();

        Sanctum::actingAs($admin);
        $this->postJson('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 500000,
            'settlement_method' => 'cash',
        ])->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('is_fully_paid', true);

        $this->assertSame('paid', $payment->fresh()->payment_status);
        $this->assertSame(1, PaymentSettlement::where('order_id', $order->id)->where('status', 'approved')->count());
    }
}
