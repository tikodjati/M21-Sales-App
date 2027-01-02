<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use App\Services\MediaStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MediaStorageServiceTest extends TestCase
{
    use RefreshDatabase;

    private function enableFakeR2(): void
    {
        config([
            'filesystems.media_disk' => 'r2',
            'filesystems.disks.r2.key' => "\xEF\xBB\xBFtest-access-key",
            'filesystems.disks.r2.secret' => "\xEF\xBB\xBFtest-secret-key",
            'filesystems.disks.r2.bucket' => "\xEF\xBB\xBFm21-sales",
            'filesystems.disks.r2.endpoint' => "\xEF\xBB\xBFhttps://acct123.r2.cloudflarestorage.com/m21-sales",
            'filesystems.disks.r2.region' => 'auto',
            'filesystems.disks.r2.public_url' => null,
            'filesystems.disks.r2.url_ttl' => 3600,
        ]);
    }

    public function test_uploads_to_r2_via_sigv4_and_generates_presigned_url(): void
    {
        $this->enableFakeR2();
        Http::fake([
            'acct123.r2.cloudflarestorage.com/*' => Http::response('', 200),
        ]);

        $service = app(MediaStorageService::class);
        $this->assertTrue($service->isR2Enabled());

        $file = UploadedFile::fake()->image('toko.jpg', 100, 100);
        $stored = $service->storeUploadedFile($file, 'stores');

        $this->assertStringStartsWith('r2:stores/', $stored);
        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && str_starts_with($request->url(), 'https://acct123.r2.cloudflarestorage.com/m21-sales/stores/')
                && str_starts_with((string) $request->header('Authorization')[0], 'AWS4-HMAC-SHA256 Credential=test-access-key/');
        });

        $url = $service->resolveUrl($stored);
        $this->assertNotNull($url);
        $this->assertStringStartsWith('https://acct123.r2.cloudflarestorage.com/m21-sales/stores/', $url);
        $this->assertStringContainsString('X-Amz-Algorithm=AWS4-HMAC-SHA256', $url);
        $this->assertStringContainsString('X-Amz-Expires=3600', $url);
        $this->assertStringContainsString('X-Amz-Signature=', $url);
        $this->assertStringNotContainsString('test-secret-key', $url);
    }

    public function test_stores_list_omits_legacy_base64_while_detail_retains_it(): void
    {
        $this->enableFakeR2();

        $sales = User::create([
            'username' => 'sales_media',
            'name' => 'Sales Media',
            'password' => 'secret123',
            'role' => 'sales',
            'status' => 'active',
        ]);

        $legacyDataUri = 'data:image/jpeg;base64,' . base64_encode('fake-jpeg-bytes');

        $storeLegacy = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0008001',
            'store_name' => 'Toko Legacy Base64',
            'owner_name' => 'Owner A',
            'phone_number' => '081200001111',
            'address' => 'Jogja',
            'latitude' => -7.8,
            'longitude' => 110.3,
            'store_image_url' => $legacyDataUri,
        ]);

        $storeR2 = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0008002',
            'store_name' => 'Toko Cloud R2',
            'owner_name' => 'Owner B',
            'phone_number' => '081200002222',
            'address' => 'Jogja',
            'latitude' => -7.8,
            'longitude' => 110.3,
            'store_image_url' => 'r2:stores/sample.jpg',
        ]);

        Sanctum::actingAs($sales);

        $list = $this->getJson('/api/stores')->assertOk();
        $rows = collect($list->json('data'))->keyBy('id');

        $this->assertTrue($rows[$storeLegacy->id]['has_store_image']);
        $this->assertNull($rows[$storeLegacy->id]['store_image_url']);

        $this->assertTrue($rows[$storeR2->id]['has_store_image']);
        $this->assertStringContainsString('X-Amz-Signature=', (string) $rows[$storeR2->id]['store_image_url']);

        // Detail toko tetap mengembalikan gambar legacy agar tidak rusak sebelum migrasi
        $detail = $this->getJson('/api/stores/' . $storeLegacy->id)->assertOk();
        $this->assertSame($legacyDataUri, $detail->json('data.store_image_url'));

        // OrderReturn::resolvedPhotoUrl() juga mendukung r2:
        $order = Order::create([
            'order_number' => 'M21-MEDIA-1',
            'user_id' => $sales->id,
            'store_id' => $storeR2->id,
            'total_amount' => 100000,
            'order_status' => 'approved',
        ]);
        Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'transfer',
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'proof_of_transfer_url' => 'r2:proofs/slip.jpg',
        ]);
        $ret = OrderReturn::create([
            'return_number' => 'RET-MEDIA-1',
            'order_id' => $order->id,
            'store_id' => $storeR2->id,
            'user_id' => $sales->id,
            'return_type' => 'delivery',
            'resolution' => 'replace_goods',
            'status' => 'pending',
            'total_return_amount' => 50000,
            'reason' => 'Rusak',
            'photo_url' => 'r2:returns/rusak.jpg',
        ]);

        $this->assertStringContainsString('X-Amz-Signature=', (string) $ret->resolvedPhotoUrl());
        $ordersRes = $this->getJson('/api/orders')->assertOk();
        $this->assertStringContainsString(
            'X-Amz-Signature=',
            (string) $ordersRes->json('data.0.payment.proof_of_transfer_url')
        );
    }
}
