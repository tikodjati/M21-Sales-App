<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\SalesShift;
use App\Models\SalesTimelineEvent;
use App\Models\Store;
use App\Models\User;
use App\Services\SalesTimelineService;
use App\Services\VisitScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesTimelineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $salesA;
    private User $salesB;
    private Store $storeA;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin M21',
            'username' => 'admin_tl',
            'password' => 'password',
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->salesA = User::create([
            'name' => 'Andriana Test',
            'username' => 'andriana_tl',
            'password' => 'password',
            'role' => 'sales',
            'status' => 'active',
        ]);

        $this->salesB = User::create([
            'name' => 'Emi Test',
            'username' => 'emi_tl',
            'password' => 'password',
            'role' => 'sales',
            'status' => 'active',
        ]);

        $scheduleService = new VisitScheduleService();
        $todayCode = $scheduleService->todayScheduleCode() ?? 'SENIN 13';

        $this->storeA = Store::create([
            'user_id' => $this->salesA->id,
            'store_code' => 'JOG-0009001',
            'store_name' => 'Toko Malioboro Satu',
            'owner_name' => 'Budi',
            'phone_number' => '081234500001',
            'address' => 'Jl. Malioboro No. 1',
            'district' => 'Gedongtengen',
            'visit_schedule' => $todayCode,
            'latitude' => -7.792842,
            'longitude' => 110.365842,
        ]);

        $this->product = Product::create([
            'sku' => 'TL-PROD-1',
            'product_name' => 'Kopi Linimasa',
            'principle' => 'M21',
            'category' => 'BEVERAGE',
            'price_pcs' => 10000,
            'price_pack' => 100000,
            'price_box' => 400000,
            'is_active' => true,
        ]);
    }

    public function test_shift_lifecycle_and_ping_distance_filtering(): void
    {
        Sanctum::actingAs($this->salesA);

        // Ping tanpa shift aktif -> 422
        $this->postJson('/api/timeline/ping', [
            'latitude' => -7.792842,
            'longitude' => 110.365842,
        ])->assertStatus(422);

        // Mulai perjalanan
        $startRes = $this->postJson('/api/timeline/shift/start', [
            'latitude' => -7.792842,
            'longitude' => 110.365842,
            'notes' => 'Berangkat dari gudang',
        ])->assertStatus(201);
        $this->assertFalse($startRes->json('already_active'));

        // Idempotent start ulang pada hari yang sama -> 200
        $repeatRes = $this->postJson('/api/timeline/shift/start', [
            'latitude' => -7.792842,
            'longitude' => 110.365842,
        ])->assertStatus(200);
        $this->assertTrue($repeatRes->json('already_active'));

        // Ping sangat dekat (< 30m) otomatis dilewati
        $nearPing = $this->postJson('/api/timeline/ping', [
            'latitude' => -7.792850,
            'longitude' => 110.365850,
        ])->assertOk();
        $this->assertFalse($nearPing->json('recorded'));
        $this->assertSame('below_min_distance', $nearPing->json('skipped_reason'));

        // Ping force=true tetap dicatat meski dekat
        $forcePing = $this->postJson('/api/timeline/ping', [
            'latitude' => -7.792850,
            'longitude' => 110.365850,
            'force' => true,
        ])->assertOk();
        $this->assertTrue($forcePing->json('recorded'));

        // Ping jauh (> 1 km) dicatat dan menambah jarak
        $farPing = $this->postJson('/api/timeline/ping', [
            'latitude' => -7.805000,
            'longitude' => 110.365842,
        ])->assertOk();
        $this->assertTrue($farPing->json('recorded'));

        // Akhiri perjalanan
        $endRes = $this->postJson('/api/timeline/shift/end', [
            'latitude' => -7.805000,
            'longitude' => 110.365842,
        ])->assertOk();
        $this->assertSame('ended', $endRes->json('shift.status'));
        $this->assertGreaterThan(1.0, (float) $endRes->json('shift.total_distance_km'));
    }

    public function test_auto_records_events_from_business_actions(): void
    {
        Sanctum::actingAs($this->salesA);

        $this->postJson('/api/timeline/shift/start', [
            'latitude' => -7.792842,
            'longitude' => 110.365842,
        ])->assertStatus(201);

        // Check-in valid (jarak ~0m)
        $checkin = $this->postJson('/api/visits/check-in', [
            'store_id' => $this->storeA->id,
            'checkin_latitude' => -7.792842,
            'checkin_longitude' => 110.365842,
        ])->assertOk();
        $visitId = $checkin->json('visit_id');

        // Buat pesanan tempo
        $order = $this->postJson('/api/orders', [
            'store_id' => $this->storeA->id,
            'visit_id' => $visitId,
            'payment_method' => 'tempo',
            'notes' => 'Buka sampai sore',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'unit' => 'pack',
                    'quantity' => 2,
                ],
            ],
        ])->assertStatus(201);
        $orderId = $order->json('order_id');

        // Pengajuan setoran sebagian (cicilan) -> menunggu verifikasi Admin (tetap tercatat di linimasa)
        $this->postJson("/api/orders/{$orderId}/mark-paid", [
            'paid_amount' => 100000,
            'settlement_method' => 'cash',
        ])->assertCreated()
            ->assertJsonPath('status', 'pending');

        // Daftar toko baru
        $this->postJson('/api/stores', [
            'store_name' => 'Toko Baru Linimasa',
            'owner_name' => 'Siti',
            'phone_number' => '081234599999',
            'address' => 'Jl. Solo KM 5',
            'latitude' => -7.783000,
            'longitude' => 110.400000,
        ])->assertStatus(201);

        // Cek check-in deviasi + cancel
        $devStore = Store::create([
            'user_id' => $this->salesA->id,
            'store_code' => 'JOG-0009999',
            'store_name' => 'Toko Deviasi',
            'owner_name' => 'Joko',
            'phone_number' => '081234500002',
            'address' => 'Jl. Kaliurang KM 4',
            'visit_schedule' => 'RABU 24',
            'latitude' => -7.760000,
            'longitude' => 110.380000,
        ]);
        $devCheckin = $this->postJson('/api/visits/check-in', [
            'store_id' => $devStore->id,
            'checkin_latitude' => -7.760000,
            'checkin_longitude' => 110.380000,
            'is_deviation' => true,
            'deviation_reason' => 'Permintaan order mendadak',
        ])->assertOk();
        $this->postJson('/api/visits/' . $devCheckin->json('visit_id') . '/cancel')->assertOk();

        $res = $this->getJson('/api/timeline')->assertOk();
        $types = collect($res->json('data.events'))->pluck('event_type')->all();

        $this->assertContains('shift_start', $types);
        $this->assertContains('checkin', $types);
        $this->assertContains('order', $types);
        $this->assertContains('payment', $types);
        $this->assertContains('new_store', $types);
        $this->assertContains('deviation_checkin', $types);
        $this->assertContains('checkin_cancel', $types);
        $this->assertSame(2, $res->json('data.summary.visit_count'));
        $this->assertSame(1, $res->json('data.summary.deviation_count'));
        $this->assertSame(1, $res->json('data.summary.order_count'));
        $this->assertSame(200000, (int) $res->json('data.summary.order_value'));
    }

    public function test_privacy_isolation_and_stale_shift_auto_close(): void
    {
        // Shift kemarin yang masih active harus auto-close saat dicek hari ini
        $yesterdayJakarta = Carbon::now(VisitScheduleService::TIMEZONE)->subDay()->toDateString();
        $staleShift = SalesShift::create([
            'user_id' => $this->salesA->id,
            'shift_date' => $yesterdayJakarta,
            'status' => 'active',
            'started_at' => now()->subDay(),
            'total_distance_km' => 0,
        ]);

        $service = app(SalesTimelineService::class);
        $this->assertNull($service->activeShiftForUser($this->salesA));
        $this->assertSame('auto_closed', $staleShift->fresh()->status);

        // BR-01: Sales B tidak boleh melihat linimasa Sales A
        Sanctum::actingAs($this->salesB);
        $this->getJson('/api/timeline?user_id=' . $this->salesA->id)->assertStatus(403);

        // Admin boleh melihat linimasa Sales A
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/timeline?user_id=' . $this->salesA->id)->assertOk();
    }

    public function test_admin_web_timeline_renders_team_summary_and_route_map(): void
    {
        $service = app(SalesTimelineService::class);
        $service->startShift($this->salesA, -7.792842, 110.365842, 'Start test');
        $service->recordEvent(
            user: $this->salesA,
            eventType: SalesTimelineEvent::TYPE_CHECKIN,
            title: 'Check-in di Toko Malioboro Satu',
            description: 'Radius 5 m',
            storeId: $this->storeA->id,
            latitude: -7.792842,
            longitude: 110.365842,
        );

        // Ringkasan Tim hari ini menampilkan toggle Live (30 dtk)
        $this->actingAs($this->admin)
            ->get('/admin/timeline')
            ->assertOk()
            ->assertSee('Linimasa Perjalanan Sales')
            ->assertSee('Andriana Test')
            ->assertSee('Sedang Perjalanan')
            ->assertSee('Live (30 dtk)');

        // Tanggal lampau tidak menampilkan toggle Live
        $yesterday = Carbon::now(VisitScheduleService::TIMEZONE)->subDay()->toDateString();
        $this->actingAs($this->admin)
            ->get('/admin/timeline?date=' . $yesterday)
            ->assertOk()
            ->assertDontSee('Live (30 dtk)');

        // Detail Rute Sales tertentu (harus memuat Leaflet self-hosted tanpa CDN unpkg)
        $this->actingAs($this->admin)
            ->get('/admin/timeline?sales_id=' . $this->salesA->id)
            ->assertOk()
            ->assertSee('Peta Rute Perjalanan')
            ->assertSee('salesRouteMap')
            ->assertSee('vendor/leaflet/leaflet.js', false)
            ->assertSee('vendor/leaflet/leaflet.css', false)
            ->assertDontSee('unpkg.com', false)
            ->assertSee('Check-in di Toko Malioboro Satu')
            ->assertSee('JOG-0009001');
    }

    public function test_anomaly_indicators_detect_missing_gps_and_idle_gap(): void
    {
        $service = app(SalesTimelineService::class);
        $shift = $service->startShift($this->salesA, null, null, 'Tanpa GPS');
        $event = SalesTimelineEvent::where('sales_shift_id', $shift['shift']->id)->first();
        $event->update(['recorded_at' => now()->subHours(3)]);
        $service->recordEvent(
            user: $this->salesA,
            eventType: SalesTimelineEvent::TYPE_DEVIATION_CHECKIN,
            title: 'Check-in tanpa GPS',
            storeId: $this->storeA->id,
            latitude: null,
            longitude: null,
            isDeviation: true,
        );

        $timeline = $service->getDailyTimeline($this->salesA, $service->todayJakarta());
        $anomalies = $timeline['summary']['anomalies'];

        $this->assertTrue($anomalies['no_gps_points']);
        $this->assertTrue($anomalies['has_long_idle']);
        $this->assertTrue($anomalies['has_deviations']);
        $this->assertContains('Belum ada GPS', $anomalies['alerts']);
        $this->assertContains('1 deviasi', $anomalies['alerts']);

        $this->actingAs($this->admin)
            ->get('/admin/timeline')
            ->assertOk()
            ->assertSee('Belum ada GPS')
            ->assertSee('1 deviasi');
    }

    public function test_work_hours_window_and_1800_auto_close(): void
    {
        $service = app(SalesTimelineService::class);

        $beforeStart = Carbon::create(2026, 12, 30, 8, 29, 0, VisitScheduleService::TIMEZONE);
        $atStart = Carbon::create(2026, 12, 30, 8, 30, 0, VisitScheduleService::TIMEZONE);
        $beforeEnd = Carbon::create(2026, 12, 30, 17, 59, 0, VisitScheduleService::TIMEZONE);
        $atEnd = Carbon::create(2026, 12, 30, 18, 0, 0, VisitScheduleService::TIMEZONE);

        $this->assertFalse($service->isWithinWorkHours($beforeStart));
        $this->assertTrue($service->isWithinWorkHours($atStart));
        $this->assertTrue($service->isWithinWorkHours($beforeEnd));
        $this->assertFalse($service->isWithinWorkHours($atEnd));

        // Shift kemarin yang masih active ditutup otomatis pada pukul 18:00 WIB hari tersebut
        $yesterdayWib = Carbon::now(VisitScheduleService::TIMEZONE)->subDay()->toDateString();
        $staleShift = SalesShift::create([
            'user_id' => $this->salesA->id,
            'shift_date' => $yesterdayWib,
            'status' => 'active',
            'started_at' => Carbon::createFromFormat('Y-m-d', $yesterdayWib, VisitScheduleService::TIMEZONE)->setTime(8, 35, 0)->utc(),
            'total_distance_km' => 0,
        ]);

        $this->assertNull($service->activeShiftForUser($this->salesA));
        $fresh = $staleShift->fresh();
        $this->assertSame('auto_closed', $fresh->status);
        $this->assertSame(
            '18:00',
            $fresh->ended_at->copy()->timezone(VisitScheduleService::TIMEZONE)->format('H:i')
        );
    }
}
