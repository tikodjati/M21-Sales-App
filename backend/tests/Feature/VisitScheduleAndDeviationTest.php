<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Models\Visit;
use App\Services\VisitScheduleService;
use Carbon\Carbon;
use Database\Seeders\StoreScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VisitScheduleAndDeviationTest extends TestCase
{
    use RefreshDatabase;

    public function test_visit_schedule_service_computes_biweekly_cycle_in_wib(): void
    {
        $svc = new VisitScheduleService();

        // Siklus 2 mingguan kontinu (jangkar Senin 28 Des 2026 = siklus 24):
        // Rab 30 Des - Sab 2 Jan 2027 = siklus 24, lalu Sen 4 Jan 2027 = siklus 13.
        $rabu24 = Carbon::create(2026, 12, 30, 10, 0, 0, 'Asia/Jakarta');
        $kamis24 = Carbon::create(2026, 12, 31, 10, 0, 0, 'Asia/Jakarta');
        $jumat24 = Carbon::create(2027, 1, 1, 10, 0, 0, 'Asia/Jakarta');
        $sabtu24 = Carbon::create(2027, 1, 2, 10, 0, 0, 'Asia/Jakarta');
        $minggu = Carbon::create(2027, 1, 3, 10, 0, 0, 'Asia/Jakarta');
        $senin13 = Carbon::create(2027, 1, 4, 10, 0, 0, 'Asia/Jakarta');
        $senin24Next = Carbon::create(2027, 1, 11, 10, 0, 0, 'Asia/Jakarta');
        $selasa13Prev = Carbon::create(2026, 12, 22, 10, 0, 0, 'Asia/Jakarta');

        $this->assertSame('RABU 24', $svc->todayScheduleCode($rabu24));
        $this->assertTrue($svc->isScheduledToday('RABU 24', $rabu24));
        $this->assertFalse($svc->isScheduledToday('RABU 13', $rabu24));

        $this->assertSame('KAMIS 24', $svc->todayScheduleCode($kamis24));
        $this->assertSame('JUMAT 24', $svc->todayScheduleCode($jumat24));
        $this->assertSame('SABTU 24', $svc->todayScheduleCode($sabtu24));
        $this->assertNull($svc->todayScheduleCode($minggu));
        $this->assertFalse($svc->isScheduledToday('SABTU 24', $minggu));

        $this->assertSame('SENIN 13', $svc->todayScheduleCode($senin13));
        $this->assertSame('SENIN 24', $svc->todayScheduleCode($senin24Next));
        $this->assertSame('SELASA 13', $svc->todayScheduleCode($selasa13Prev));
        $this->assertTrue($svc->isScheduledToday('selasa 13 ', $selasa13Prev));

        // Meta() harus konsisten dengan cycleForDate()
        $meta = $svc->meta($rabu24);
        $this->assertSame('24', $meta['cycle']);
        $this->assertSame('RABU 24', $meta['schedule_code']);

        // Normalisasi nilai kosong / 0 / NON AKTIF
        $this->assertNull($svc->normalizeSchedule('0'));
        $this->assertNull($svc->normalizeSchedule('NON AKTIF'));
        $this->assertNull($svc->normalizeSchedule('   '));
        $this->assertSame('RABU 13', $svc->normalizeSchedule('rabu   13 '));
    }

    public function test_store_schedule_seeder_imports_1400_stores_and_4_sales_idempotently(): void
    {
        $this->seed(StoreScheduleSeeder::class);
        $this->seed(StoreScheduleSeeder::class); // idempoten

        $this->assertSame(4, User::where('role', 'sales')->count());
        $this->assertSame(1400, Store::count());
        $this->assertSame(496, Store::whereHas('user', fn ($q) => $q->where('username', 'andriana'))->count());
        $this->assertSame(410, Store::whereHas('user', fn ($q) => $q->where('username', 'emi'))->count());
        $this->assertSame(406, Store::whereHas('user', fn ($q) => $q->where('username', 'yusdi'))->count());
        $this->assertSame(88, Store::whereHas('user', fn ($q) => $q->where('username', 'alberto'))->count());
        $this->assertSame(16, Store::whereNull('latitude')->count());
        $this->assertSame(1384, Store::whereNotNull('latitude')->whereNotNull('longitude')->count());
    }

    public function test_api_filters_today_schedule_records_deviation_and_blocks_missing_gps(): void
    {
        $svc = new VisitScheduleService();
        $todayCode = $svc->todayScheduleCode() ?? 'SENIN 13';
        $otherCode = $todayCode === 'SENIN 13' ? 'SELASA 24' : 'SENIN 13';

        $admin = User::create([
            'username' => 'admin',
            'name' => 'Admin M21',
            'password' => 'admin123',
            'role' => 'admin',
            'status' => 'active',
        ]);
        $sales = User::create([
            'username' => 'sales_sched',
            'name' => 'Andriana Test',
            'password' => 'sales123',
            'role' => 'sales',
            'status' => 'active',
        ]);

        $scheduledStore = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-SCH-1',
            'store_name' => 'Toko Jadwal Hari Ini',
            'owner_name' => 'Pak A',
            'phone_number' => null,
            'address' => 'Jl. Malioboro',
            'district' => 'DANUREJAN',
            'latitude' => -7.7928,
            'longitude' => 110.3658,
            'visit_schedule' => $todayCode,
        ]);

        $offStore = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-OFF-2',
            'store_name' => 'Toko Luar Jadwal',
            'owner_name' => 'Pak B',
            'phone_number' => null,
            'address' => 'Jl. Kaliurang',
            'district' => 'DEPOK',
            'latitude' => -7.7500,
            'longitude' => 110.3800,
            'visit_schedule' => $otherCode,
        ]);

        $noGpsStore = Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-NOGPS-3',
            'store_name' => 'Toko Tanpa GPS',
            'owner_name' => 'Pak C',
            'phone_number' => null,
            'address' => 'Jl. Parangtritis',
            'latitude' => null,
            'longitude' => null,
            'visit_schedule' => $todayCode,
        ]);

        Sanctum::actingAs($sales);

        // 1. Default GET /api/stores returns schedule_meta + all stores
        $allRes = $this->getJson('/api/stores');
        $allRes->assertOk()
            ->assertJsonPath('schedule_meta.schedule_code', $svc->todayScheduleCode())
            ->assertJsonCount(3, 'data');

        // 2. GET /api/stores?schedule=today returns only today's scheduled stores (unless Sunday)
        $todayRes = $this->getJson('/api/stores?schedule=today');
        $todayRes->assertOk();
        if ($svc->todayScheduleCode() !== null) {
            $todayRes->assertJsonCount(2, 'data');
        } else {
            $todayRes->assertJsonCount(0, 'data');
        }

        // 3. Check-in on store without GPS returns 422 cleanly
        $this->postJson('/api/visits/check-in', [
            'store_id' => $noGpsStore->id,
            'checkin_latitude' => -7.79,
            'checkin_longitude' => 110.36,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Koordinat GPS toko ini belum diatur. Hubungi admin untuk melengkapi titik lokasi terlebih dahulu.']);

        // 4. Check-in on off-schedule store automatically marks is_deviation = true
        $devRes = $this->postJson('/api/visits/check-in', [
            'store_id' => $offStore->id,
            'checkin_latitude' => -7.7500,
            'checkin_longitude' => 110.3800,
            'is_deviation' => true,
            'deviation_reason' => 'Permintaan order mendadak dari toko',
        ]);
        $devRes->assertOk()
            ->assertJsonPath('is_deviation', true)
            ->assertJsonPath('deviation_reason', 'Permintaan order mendadak dari toko');

        $this->assertTrue((bool) Visit::find($devRes->json('visit_id'))->is_deviation);

        // 4b. GET /api/stores & Web Admin /admin/stores reflect checked_in_today highlight
        $afterStores = $this->getJson('/api/stores')->json('data');
        $offAfter = collect($afterStores)->firstWhere('id', $offStore->id);
        $schedAfter = collect($afterStores)->firstWhere('id', $scheduledStore->id);
        $this->assertTrue((bool) $offAfter['checked_in_today']);
        $this->assertSame(1, (int) $offAfter['today_visit_count']);
        $this->assertNotNull($offAfter['last_checkin_today_at']);
        $this->assertFalse((bool) $schedAfter['checked_in_today']);

        $this->actingAs($admin)
            ->get(route('admin.stores.index', ['schedule' => $otherCode]))
            ->assertOk()
            ->assertSee('Sudah Check-in')
            ->assertSee('Deviasi');

        // 5. Web Admin /admin/stores filters by schedule cleanly
        $this->actingAs($admin)
            ->get(route('admin.stores.index', ['schedule' => $otherCode]))
            ->assertOk()
            ->assertSee('Toko Luar Jadwal')
            ->assertDontSee('Toko Jadwal Hari Ini');
    }

    public function test_new_store_auto_generates_sequential_jog_store_code(): void
    {
        $sales = User::create([
            'username' => 'andriana',
            'name' => 'ANDRIANA YULIASTUTI',
            'password' => 'andriana123',
            'role' => 'sales',
            'status' => 'active',
        ]);

        // Ketika kosong -> JOG-0001
        $this->assertSame('JOG-0001', Store::generateNextStoreCode());

        Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0002320',
            'store_name' => 'Toko Terakhir Excel',
            'owner_name' => 'Pak Dedi',
            'phone_number' => null,
            'address' => 'Jl. Solo',
            'latitude' => -7.78,
            'longitude' => 110.40,
        ]);

        Sanctum::actingAs($sales);
        $res1 = $this->postJson('/api/stores', [
            'store_name' => 'Toko Baru Satu',
            'owner_name' => 'Ibu Rina',
            'phone_number' => '081200009911',
            'address' => 'Jl. Godean KM 5',
            'latitude' => -7.77,
            'longitude' => 110.31,
        ]);
        $res1->assertCreated()
            ->assertJsonPath('data.store_code', 'JOG-0002321');

        $res2 = $this->postJson('/api/stores', [
            'store_name' => 'Toko Baru Dua',
            'owner_name' => 'Pak Budi',
            'phone_number' => '081200009922',
            'address' => 'Jl. Bantul KM 4',
            'latitude' => -7.82,
            'longitude' => 110.35,
        ]);
        $res2->assertCreated()
            ->assertJsonPath('data.store_code', 'JOG-0002322');

        // Saat kode melampaui 9999 -> tetap valid & ter-padding 7 digit (JOG-0010001)
        Store::create([
            'user_id' => $sales->id,
            'store_code' => 'JOG-0010000',
            'store_name' => 'Toko Lima Digit',
            'owner_name' => 'Pak Adi',
            'phone_number' => null,
            'address' => 'Jl. Wates',
            'latitude' => -7.80,
            'longitude' => 110.20,
        ]);
        $this->assertSame('JOG-0010001', Store::generateNextStoreCode());
    }

    public function test_cleanup_legacy_data_seeder_removes_non_excel_sales_stores_and_orders(): void
    {
        $admin = User::create([
            'username' => 'admin',
            'name' => 'Admin M21',
            'password' => 'admin123',
            'role' => 'admin',
            'status' => 'active',
        ]);
        $legacySales = User::create([
            'username' => 'sales1',
            'name' => 'Budi Demo',
            'password' => 'sales123',
            'role' => 'sales',
            'status' => 'active',
        ]);
        $excelSales = User::create([
            'username' => 'andriana',
            'name' => 'ANDRIANA YULIASTUTI',
            'password' => 'andriana123',
            'role' => 'sales',
            'status' => 'active',
        ]);

        $legacyStore = Store::create([
            'user_id' => $legacySales->id,
            'store_code' => null,
            'store_name' => 'Toko Demo Lama',
            'owner_name' => 'Demo',
            'phone_number' => '081111111111',
            'address' => 'Demo',
            'latitude' => -7.79,
            'longitude' => 110.36,
        ]);
        $excelStore = Store::create([
            'user_id' => $excelSales->id,
            'store_code' => 'JOG-000747',
            'store_name' => 'PUSPO TOKO',
            'owner_name' => 'PUSPO TOKO',
            'phone_number' => null,
            'address' => 'Baciro',
            'latitude' => -7.7892,
            'longitude' => 110.3910,
            'visit_schedule' => 'JUMAT 24',
        ]);

        \App\Models\Order::create([
            'order_number' => 'M21-OLD-0001',
            'user_id' => $legacySales->id,
            'store_id' => $legacyStore->id,
            'total_amount' => 100000,
            'order_status' => 'approved',
        ]);

        $this->seed(\Database\Seeders\CleanupLegacyDataSeeder::class);

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'username' => 'admin']);
        $this->assertDatabaseHas('users', ['id' => $excelSales->id, 'username' => 'andriana']);
        $this->assertDatabaseMissing('users', ['id' => $legacySales->id]);
        $this->assertDatabaseHas('stores', ['id' => $excelStore->id, 'store_code' => 'JOG-000747']);
        $this->assertDatabaseMissing('stores', ['id' => $legacyStore->id]);
        $this->assertSame(0, \App\Models\Order::count());
        $this->assertSame(0, Visit::count());
    }

    public function test_new_store_defaults_to_today_schedule_so_sales_can_execute_immediately(): void
    {
        $sales = User::create([
            'username' => 'alberto_test',
            'name' => 'Y ALBERTO FEBRIANTO',
            'password' => 'secret123',
            'role' => 'sales',
            'status' => 'active',
        ]);
        Sanctum::actingAs($sales);

        $todayCode = (new VisitScheduleService())->todayScheduleCode();

        $res = $this->postJson('/api/stores', [
            'store_name' => 'Tes NOO Langsung Jalan',
            'owner_name' => 'Rahmat',
            'phone_number' => '081299887766',
            'address' => 'Sorosutan, Umbulharjo, Yogyakarta',
            'latitude' => -7.8215,
            'longitude' => 110.3836,
        ])->assertStatus(201);

        $this->assertSame($todayCode, $res->json('data.visit_schedule'));
        if ($todayCode !== null) {
            $this->assertTrue($res->json('data.is_scheduled_today'));
        }
    }
}
