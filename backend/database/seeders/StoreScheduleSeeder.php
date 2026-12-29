<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\User;
use App\Services\VisitScheduleService;
use Illuminate\Database\Seeder;

class StoreScheduleSeeder extends Seeder
{
    public const SALES_ACCOUNTS = [
        [
            'username' => 'andriana',
            'name' => 'ANDRIANA YULIASTUTI',
            'password' => 'andriana123',
        ],
        [
            'username' => 'emi',
            'name' => 'EMI WIDIYATI',
            'password' => 'emi123',
        ],
        [
            'username' => 'yusdi',
            'name' => 'YUSDI CATUR RIMAWAN',
            'password' => 'yusdi123',
        ],
        [
            'username' => 'alberto',
            'name' => 'Y ALBERTO FEBRIANTO',
            'password' => 'alberto123',
        ],
    ];

    public function run(): void
    {
        // 1. Buat 4 akun sales aktif dari file jadwal (idempoten, tidak menyentuh admin / sales1)
        $userIdsByUsername = [];
        foreach (self::SALES_ACCOUNTS as $acct) {
            $user = User::firstOrCreate(
                ['username' => $acct['username']],
                [
                    'name' => $acct['name'],
                    'password' => $acct['password'],
                    'role' => 'sales',
                    'status' => 'active',
                ]
            );
            $userIdsByUsername[$acct['username']] = (int) $user->id;
        }

        // 2. Muat data 1.400 toko bersih dari JSON terverifikasi
        $jsonPath = database_path('seeders/data/stores_schedule_28des.json');
        if (!is_file($jsonPath)) {
            return;
        }

        $items = json_decode((string) file_get_contents($jsonPath), true);
        if (!is_array($items) || empty($items)) {
            return;
        }

        $existingCodes = array_fill_keys(
            Store::whereNotNull('store_code')->pluck('store_code')->map(fn ($v) => strtoupper((string) $v))->all(),
            true
        );

        $scheduleService = new VisitScheduleService();
        $now = now();
        $toInsert = [];

        foreach ($items as $item) {
            $username = (string) ($item['u'] ?? '');
            $userId = $userIdsByUsername[$username] ?? null;
            if ($userId === null) {
                continue;
            }

            $code = isset($item['c']) && trim((string) $item['c']) !== ''
                ? strtoupper(trim((string) $item['c']))
                : null;
            if ($code !== null && isset($existingCodes[$code])) {
                continue;
            }
            if ($code !== null) {
                $existingCodes[$code] = true;
            }

            $storeName = trim((string) ($item['n'] ?? ''));
            if ($storeName === '') {
                continue;
            }

            $toInsert[] = [
                'user_id' => $userId,
                'store_code' => $code,
                'store_name' => $storeName,
                'owner_name' => $storeName,
                'phone_number' => null,
                'address' => trim((string) ($item['a'] ?? '-')) ?: '-',
                'district' => isset($item['d']) && trim((string) $item['d']) !== '' ? trim((string) $item['d']) : null,
                'latitude' => isset($item['la']) && is_numeric($item['la']) ? (float) $item['la'] : null,
                'longitude' => isset($item['lo']) && is_numeric($item['lo']) ? (float) $item['lo'] : null,
                'maps_url' => isset($item['m']) && trim((string) $item['m']) !== '' ? trim((string) $item['m']) : null,
                'visit_schedule' => $scheduleService->normalizeSchedule($item['s'] ?? null),
                'store_image_url' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (!empty($toInsert)) {
            foreach (array_chunk($toInsert, 200) as $chunk) {
                Store::insertOrIgnore($chunk);
            }
        }
    }
}
