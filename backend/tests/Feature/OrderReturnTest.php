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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderReturnTest extends TestCase
{
    use RefreshDatabase;

    private static int $fixtureCounter = 1;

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

    private function seedOrderFixture(
        User $sales,
        string $paymentMethod = 'tempo',
        string $paymentStatus = 'pending',
        float $paidAmount = 0.0,
        int $qty = 5,
        float $unitPrice = 100000.0
    ): array {
        $seq = self::$fixtureCounter++;

        $store = Store::create([
            'user_id' => $sales->id,
            'store_name' => 'Toko Makmur Retur ' . $seq,
            'owner_name' => 'Pak Hendra ' . $seq,
            'phone_number' => '08123456' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'address' => 'Jl. Solo KM 5, Sleman',
            'latitude' => -7.782,
            'longitude' => 110.405,
        ]);

        $product = Product::create([
            'product_name' => 'Wafer M21 Cokelat ' . $seq,
            'price_pcs' => 0,
            'price_pack' => $unitPrice,
            'price_box' => $unitPrice * 4,
            'is_active' => true,
        ]);

        $subtotal = $qty * $unitPrice;
        $order = Order::create([
            'order_number' => 'M21-20261228-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'user_id' => $sales->id,
            'store_id' => $store->id,
            'total_amount' => $subtotal,
            'order_status' => 'approved',
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'unit' => 'pack',
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'is_discount_requested' => false,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'subtotal' => $subtotal,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'paid_amount' => $paymentStatus === 'paid' ? $subtotal : $paidAmount,
            'due_date' => $paymentMethod === 'tempo' ? now()->addDays(14)->toDateString() : null,
        ]);

        return [$store, $product, $order, $item, $payment];
    }

    public function test_sales_can_submit_delivery_return_with_guards_and_admin_approval_adjusts_bill(): void
    {
        Storage::fake('public');

        $admin = $this->createAdmin();
        $sales1 = $this->createSales('sales1', 'Budi Sales');
        $sales2 = $this->createSales('sales2', 'Rina Sales');

        [, , $order, $item] = $this->seedOrderFixture($sales1, 'tempo', 'pending', 0.0, 5, 100000.0);

        // 1. Sales lain tidak boleh mengajukan retur pada pesanan sales1
        Sanctum::actingAs($sales2);
        $this->postJson('/api/returns', [
            'order_id' => $order->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'reason' => 'Barang rusak saat kirim',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 1, 'item_condition' => 'damaged'],
            ],
        ])->assertForbidden();

        // 2. Nota belum dibayar sama sekali -> refund_cash ditolak (422)
        Sanctum::actingAs($sales1);
        $this->postJson('/api/returns', [
            'order_id' => $order->id,
            'return_type' => 'delivery',
            'resolution' => 'refund_cash',
            'reason' => 'Coba refund sebelum bayar',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 1, 'item_condition' => 'damaged'],
            ],
        ])->assertStatus(422);

        // 3. Sales pemilik order mengajukan Retur Kiriman 2 pack (Rp 200.000) dengan foto bukti -> wajib pending approval Admin
        $photo = UploadedFile::fake()->create('retur.jpg', 120, 'image/jpeg');
        $createRes = $this->post('/api/returns', [
            'order_id' => $order->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'reason' => 'Kemasan bocor saat tiba di toko',
            'notes' => '2 pack sobek di bagian pojok',
            'items' => json_encode([
                ['order_item_id' => $item->id, 'quantity' => 2, 'item_condition' => 'damaged'],
            ]),
            'photo' => $photo,
        ], ['Accept' => 'application/json']);

        $createRes->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_return_amount', 200000)
            ->assertJsonPath('data.return_type', 'delivery');

        $returnId = $createRes->json('data.id');
        $this->assertNotNull($createRes->json('data.photo_url'));

        // 4. Over-return guard: sisa tersedia 3 pack, ajukan 4 pack harus 422
        $this->postJson('/api/returns', [
            'order_id' => $order->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'reason' => 'Rusak tambahan',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 4, 'item_condition' => 'damaged'],
            ],
        ])->assertStatus(422);

        // 5. Pesanan dengan pengajuan retur tidak boleh dibatalkan
        $this->postJson('/api/orders/' . $order->id . '/cancel')->assertStatus(422);

        // 6. GET /api/orders melaporkan pending_return_count = 1 dan returnable_quantity = 3; tagihan belum terpotong sebelum approval Admin
        $ordersRes = $this->getJson('/api/orders')->assertOk();
        $orderRow = $ordersRes->json('data.0');
        $this->assertSame(1, $orderRow['pending_return_count']);
        $this->assertEquals(500000.0, (float) $orderRow['net_amount']);
        $this->assertSame(2, $orderRow['items'][0]['returned_quantity']);
        $this->assertSame(3, $orderRow['items'][0]['returnable_quantity']);

        // 7. Admin meninjau daftar retur & menyetujui pengajuan retur sales
        $this->actingAs($admin);
        $this->get('/admin/returns')
            ->assertOk()
            ->assertSee('Approval Retur Kiriman')
            ->assertSee('Kemasan bocor saat tiba di toko');

        $this->get('/admin/returns/' . $returnId)
            ->assertOk()
            ->assertSee('Setujui Pengajuan Retur');

        $this->post('/admin/returns/' . $returnId . '/approve', [
            'admin_note' => 'Barang rusak diterima gudang',
        ])->assertRedirect();

        $ret = OrderReturn::findOrFail($returnId);
        $this->assertSame('approved', $ret->status);
        $this->assertSame($admin->id, $ret->approved_by);

        // 8. Tagihan bersih kini Rp 300.000 (500rb - 200rb), gross tetap Rp 500.000
        $freshOrder = $order->fresh(['payment', 'returns']);
        $this->assertEquals(500000.0, (float) $freshOrder->total_amount);
        $this->assertEquals(200000.0, $freshOrder->approvedReturnDeduction());
        $this->assertEquals(300000.0, $freshOrder->netAmount());
        $this->assertEquals(300000.0, $freshOrder->remainingAmount());

        // 9. Sales mengajukan pelunasan sisa tagihan Rp 300.000 via API -> wajib pending verifikasi Admin
        Sanctum::actingAs($sales1);
        $settleRes = $this->postJson('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 300000,
            'settlement_method' => 'cash',
        ])->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('is_fully_paid', false)
            ->assertJsonPath('remaining_amount', 300000);

        $this->assertSame('pending', $order->payment->fresh()->payment_status);
        $this->assertEquals(0.0, (float) $order->payment->fresh()->paid_amount);

        // Admin memverifikasi setoran -> barulah tagihan menjadi lunas!
        $this->actingAs($admin)
            ->post('/admin/orders/' . $order->id . '/settlements/' . $settleRes->json('pending_settlement_id') . '/verify')
            ->assertRedirect();

        $this->assertSame('paid', $order->payment->fresh()->payment_status);
        $this->assertEquals(300000.0, (float) $order->payment->fresh()->paid_amount);

        // 10. GET /api/returns mengembalikan retur milik sales1 dengan catatan admin
        $this->getJson('/api/returns')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'approved')
            ->assertJsonPath('data.0.admin_note', 'Barang rusak diterima gudang');
    }

    public function test_approving_full_deduct_bill_return_auto_marks_order_paid(): void
    {
        $admin = $this->createAdmin();
        $sales = $this->createSales();
        [, , $order, $item] = $this->seedOrderFixture($sales, 'tempo', 'pending', 200000.0, 5, 100000.0);

        Sanctum::actingAs($sales);
        $res = $this->postJson('/api/returns', [
            'order_id' => $order->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'reason' => 'Produk mendekati kadaluwarsa',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 3, 'item_condition' => 'expired'],
            ],
        ])->assertCreated();

        $this->actingAs($admin)
            ->post('/admin/returns/' . $res->json('data.id') . '/approve')
            ->assertRedirect();

        $freshOrder = $order->fresh(['payment', 'returns']);
        $this->assertSame('paid', $freshOrder->payment->payment_status);
        $this->assertEquals(200000.0, (float) $freshOrder->payment->paid_amount);
        $this->assertEquals(0.0, $freshOrder->remainingAmount());
        $this->assertFalse($freshOrder->isSettledByReturn());
    }

    public function test_full_deduct_bill_return_on_unpaid_order_keeps_paid_amount_zero_for_cash_reconciliation(): void
    {
        $admin = $this->createAdmin();
        $sales = $this->createSales();
        [, , $order, $item] = $this->seedOrderFixture($sales, 'tempo', 'pending', 0.0, 5, 100000.0);

        // Ajukan retur penuh 5 pack @100rb = Rp 500.000 dengan kas masuk Rp 0
        Sanctum::actingAs($sales);
        $res = $this->postJson('/api/returns', [
            'order_id' => $order->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'reason' => 'Seluruh barang rusak saat pengiriman',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 5, 'item_condition' => 'damaged'],
            ],
        ])->assertCreated();

        $this->actingAs($admin)
            ->post('/admin/returns/' . $res->json('data.id') . '/approve')
            ->assertRedirect();

        $freshOrder = $order->fresh(['payment', 'returns']);
        $this->assertSame('paid', $freshOrder->payment->payment_status);
        $this->assertEquals(0.0, (float) $freshOrder->payment->paid_amount);
        $this->assertEquals(0.0, $freshOrder->effectivePaidAmount());
        $this->assertEquals(0.0, $freshOrder->netAmount());
        $this->assertEquals(0.0, $freshOrder->remainingAmount());
        $this->assertTrue($freshOrder->isSettledByReturn());

        $this->get('/admin/orders/' . $order->id)
            ->assertOk()
            ->assertSee('Tertutup Retur');
    }

    public function test_deduct_bill_return_respects_pending_payment_settlement(): void
    {
        $sales = $this->createSales();
        [, , $order, $item] = $this->seedOrderFixture($sales, 'tempo', 'pending', 0.0, 5, 100000.0);

        Sanctum::actingAs($sales);
        // Sales sudah mengajukan setoran Rp 400.000 yang masih menunggu verifikasi Admin
        $this->postJson('/api/orders/' . $order->id . '/mark-paid', [
            'paid_amount' => 400000,
            'settlement_method' => 'cash',
        ])->assertCreated();

        // Retur deduct_bill Rp 200.000 melebihi sisa Rp 100.000 yang belum diklaim -> wajib ditolak 422
        $this->postJson('/api/returns', [
            'order_id' => $order->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'reason' => 'Kemasan penyok',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 2, 'item_condition' => 'damaged'],
            ],
        ])->assertStatus(422);
    }

    public function test_rejecting_return_requires_admin_note_and_restores_returnable_quantity(): void
    {
        $admin = $this->createAdmin();
        $sales = $this->createSales();
        [, , $order, $item] = $this->seedOrderFixture($sales, 'tempo', 'pending', 0.0, 4, 100000.0);

        Sanctum::actingAs($sales);
        $res = $this->postJson('/api/returns', [
            'order_id' => $order->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'reason' => 'Salah kirim',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 4, 'item_condition' => 'good'],
            ],
        ])->assertCreated();

        $returnId = $res->json('data.id');
        $this->assertSame(4, $order->fresh()->returnedQuantityForItem($item->id));

        $this->actingAs($admin)
            ->post('/admin/returns/' . $returnId . '/reject', ['admin_note' => ''])
            ->assertSessionHasErrors('admin_note');

        $this->actingAs($admin)
            ->post('/admin/returns/' . $returnId . '/reject', ['admin_note' => 'Foto bukti tidak jelas'])
            ->assertRedirect();

        $this->assertSame('rejected', OrderReturn::findOrFail($returnId)->status);
        $this->assertSame(0, $order->fresh()->returnedQuantityForItem($item->id));
    }

    public function test_paid_order_supports_replace_goods_and_cash_or_transfer_refund_with_admin_approval(): void
    {
        $admin = $this->createAdmin();
        $sales = $this->createSales();

        // Nota 1: Tempo Rp 500.000 -> Sales ajukan Retur Tagihan Rp 75.000 -> wajib pending dulu, lalu disetujui Admin
        [, , $tempoOrder] = $this->seedOrderFixture($sales, 'tempo', 'pending', 0.0, 5, 100000.0);

        Sanctum::actingAs($sales);
        $billingRes = $this->postJson('/api/returns', [
            'order_id' => $tempoOrder->id,
            'return_type' => 'billing',
            'resolution' => 'deduct_bill',
            'reason' => 'Selisih harga / salah hitung tagihan',
            'adjustment_amount' => 75000,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        // Sebelum approval Admin, tagihan belum berubah
        $this->assertEquals(500000.0, $tempoOrder->fresh()->netAmount());

        // Setelah approval Admin, tagihan dipotong Rp 75.000
        $this->actingAs($admin)
            ->post('/admin/returns/' . $billingRes->json('data.id') . '/approve')
            ->assertRedirect();

        $tempoFresh = $tempoOrder->fresh(['payment', 'returns']);
        $this->assertEquals(75000.0, $tempoFresh->approvedReturnDeduction());
        $this->assertEquals(425000.0, $tempoFresh->netAmount());
        $this->assertEquals(425000.0, $tempoFresh->remainingAmount());

        // Nota 2: Cash Lunas Rp 300.000 (3 pack @100rb)
        [, , $cashOrder, $cashItem] = $this->seedOrderFixture($sales, 'cash', 'paid', 300000.0, 3, 100000.0);

        Sanctum::actingAs($sales);
        // deduct_bill ditolak pada nota lunas
        $this->postJson('/api/returns', [
            'order_id' => $cashOrder->id,
            'return_type' => 'delivery',
            'resolution' => 'deduct_bill',
            'reason' => 'Barang rusak',
            'items' => [
                ['order_item_id' => $cashItem->id, 'quantity' => 1, 'item_condition' => 'damaged'],
            ],
        ])->assertStatus(422);

        // 1 pack Tukar Barang -> disetujui Admin (tidak mengurangi omzet)
        $replaceRes = $this->postJson('/api/returns', [
            'order_id' => $cashOrder->id,
            'return_type' => 'delivery',
            'resolution' => 'replace_goods',
            'reason' => 'Tukar barang rusak',
            'items' => [
                ['order_item_id' => $cashItem->id, 'quantity' => 1, 'item_condition' => 'damaged'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.resolution_label', 'Tukar Barang');

        // 1 pack Refund Transfer -> disetujui Admin (mengurangi omzet Rp 100.000)
        $refundTransferRes = $this->postJson('/api/returns', [
            'order_id' => $cashOrder->id,
            'return_type' => 'delivery',
            'resolution' => 'refund_transfer',
            'reason' => 'Refund barang bocor via transfer',
            'notes' => 'Rekening Refund: BRI 123456 a.n. Toko Makmur',
            'items' => [
                ['order_item_id' => $cashItem->id, 'quantity' => 1, 'item_condition' => 'damaged'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.resolution_label', 'Refund Transfer');

        // 1 pack Refund Tunai -> disetujui Admin (mengurangi omzet Rp 100.000)
        $refundCashRes = $this->postJson('/api/returns', [
            'order_id' => $cashOrder->id,
            'return_type' => 'delivery',
            'resolution' => 'refund_cash',
            'reason' => 'Refund tunai di toko',
            'items' => [
                ['order_item_id' => $cashItem->id, 'quantity' => 1, 'item_condition' => 'expired'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.resolution_label', 'Refund Tunai');

        $this->actingAs($admin);
        $this->post('/admin/returns/' . $replaceRes->json('data.id') . '/approve')->assertRedirect();
        $this->post('/admin/returns/' . $refundTransferRes->json('data.id') . '/approve')->assertRedirect();
        $this->post('/admin/returns/' . $refundCashRes->json('data.id') . '/approve')->assertRedirect();

        // Dashboard Net Omzet = (500.000 + 300.000) - (75.000 deduct_bill + 100.000 refund_transfer + 100.000 refund_cash) = Rp 525.000
        // (replace_goods Rp 100.000 TIDAK mengurangi omzet!)
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Rp 525.000')
            ->assertSee('Retur -Rp 275.000');

        // Halaman detail order menampilkan Potongan Retur & Riwayat Retur
        $this->get('/admin/orders/' . $tempoOrder->id)
            ->assertOk()
            ->assertSee('Potongan Retur Disetujui')
            ->assertSee('Rp 425.000')
            ->assertSee('Riwayat Retur Nota Ini');
    }
}
