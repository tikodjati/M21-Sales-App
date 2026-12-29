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

        // 29 Des 2026 = Selasa minggu ke-5 -> siklus 13
        $selasa13 = Carbon::create(2026, 12, 29, 10, 0, 0, 'Asia/Jakarta');
        $this->assertSame('SELASA 13', $svc->todayScheduleCode($selasa13));
        $this->assertTrue($svc->isScheduledToday('SELASA 13', $selasa13));
        $this->assertFalse($svc->isScheduledToday('SELASA 24', $selasa13));

        // 8 Des 2026 = Selasa minggu ke-2 -> siklus 24
        $selasa24 = Carbon::create(2026, 12, 8, 10, 0, 0, 'Asia/Jakarta');
        $this->assertSame('SELASA 24', $svc->todayScheduleCode($selasa24));
        $this->assertTrue($svc->isScheduledToday('selasa 24 ', $selasa24));

        // 27 Des 2026 = Minggu -> libur (null)
        $minggu = Carbon::create(2026, 12, 27, 10, 0, 0, 'Asia/Jakarta');
        $this->assertNull($svc->todayScheduleCode($minggu));
        $this->assertFalse($svc->isScheduledToday('SELASA 13', $minggu));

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

        // 5. Web Admin /admin/stores filters by schedule cleanly
        $this->actingAs($admin)
            ->get(route('admin.stores.index', ['schedule' => $otherCode]))
            ->assertOk()
            ->assertSee('Toko Luar Jadwal')
            ->assertDontSee('Toko Jadwal Hari Ini');
    }
}
