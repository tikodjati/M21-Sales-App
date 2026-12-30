<?php

namespace App\Services;

use App\Models\SalesShift;
use App\Models\SalesTimelineEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SalesTimelineService
{
    public const MIN_PING_DISTANCE_METERS = 30.0;
    public const WORK_START_HOUR = 8;
    public const WORK_START_MINUTE = 30;
    public const WORK_END_HOUR = 18;
    public const WORK_END_MINUTE = 0;
    public const WORK_HOURS_LABEL = '08:30 - 18:00 WIB';

    public function todayJakarta(): string
    {
        return Carbon::now(VisitScheduleService::TIMEZONE)->toDateString();
    }

    public function isWithinWorkHours(?Carbon $reference = null): bool
    {
        $nowWib = $reference
            ? $reference->copy()->timezone(VisitScheduleService::TIMEZONE)
            : Carbon::now(VisitScheduleService::TIMEZONE);
        $minutes = ($nowWib->hour * 60) + $nowWib->minute;
        $start = (self::WORK_START_HOUR * 60) + self::WORK_START_MINUTE; // 510 (08:30)
        $end = (self::WORK_END_HOUR * 60) + self::WORK_END_MINUTE;       // 1080 (18:00)
        return $minutes >= $start && $minutes < $end;
    }

    public function parseDateJakarta(?string $rawDate): string
    {
        $candidate = trim((string) $rawDate);
        if ($candidate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate) === 1) {
            try {
                return Carbon::createFromFormat('Y-m-d', $candidate, VisitScheduleService::TIMEZONE)->toDateString();
            } catch (\Throwable) {
                return $this->todayJakarta();
            }
        }
        return $this->todayJakarta();
    }

    /**
     * Mengambil shift aktif hari ini (WIB).
     * Shift lama dari hari sebelumnya, atau shift jam kerja yang sudah melewati 18:00 WIB, otomatis ditutup.
     */
    public function activeShiftForUser(User $user): ?SalesShift
    {
        $nowWib = Carbon::now(VisitScheduleService::TIMEZONE);
        $today = $nowWib->toDateString();

        $staleShifts = SalesShift::where('user_id', $user->id)
            ->where('status', 'active')
            ->whereDate('shift_date', '<', $today)
            ->get();

        foreach ($staleShifts as $stale) {
            $this->autoCloseShift($stale);
        }

        $todayShift = SalesShift::where('user_id', $user->id)
            ->whereDate('shift_date', $today)
            ->where('status', 'active')
            ->latest('started_at')
            ->first();

        if ($todayShift) {
            $cutoffUtc = Carbon::createFromFormat('Y-m-d', $today, VisitScheduleService::TIMEZONE)
                ->setTime(self::WORK_END_HOUR, self::WORK_END_MINUTE, 0)
                ->utc();

            // Jika dimulai pada jam kerja (< 18:00 WIB) dan sekarang sudah >= 18:00 WIB, tutup otomatis di 18:00
            if (
                $todayShift->started_at
                && $todayShift->started_at->lt($cutoffUtc)
                && $nowWib->copy()->utc()->greaterThanOrEqualTo($cutoffUtc)
            ) {
                $this->autoCloseShift($todayShift);
                return null;
            }
        }

        return $todayShift;
    }

    /**
     * Mulai perjalanan kerja sales (idempotent jika sudah aktif hari ini).
     *
     * @return array{shift: SalesShift, already_active: bool}
     */
    public function startShift(User $user, ?float $lat, ?float $lng, ?string $notes = null): array
    {
        $existing = $this->activeShiftForUser($user);
        if ($existing) {
            return [
                'shift' => $existing,
                'already_active' => true,
            ];
        }

        $today = $this->todayJakarta();
        $cleanNotes = trim((string) $notes);

        $shift = SalesShift::create([
            'user_id' => $user->id,
            'shift_date' => $today,
            'status' => 'active',
            'started_at' => now(),
            'start_latitude' => $lat,
            'start_longitude' => $lng,
            'total_distance_km' => 0,
            'notes' => $cleanNotes !== '' ? mb_substr($cleanNotes, 0, 255) : null,
        ]);

        $this->recordEvent(
            user: $user,
            eventType: SalesTimelineEvent::TYPE_SHIFT_START,
            title: 'Mulai Perjalanan',
            description: $cleanNotes !== '' ? $cleanNotes : 'Sesi perjalanan lapangan dimulai.',
            storeId: null,
            amount: null,
            latitude: $lat,
            longitude: $lng,
            isDeviation: false,
            meta: null,
            shift: $shift,
        );

        return [
            'shift' => $shift->fresh(),
            'already_active' => false,
        ];
    }

    /**
     * Akhiri sesi perjalanan aktif sales dan hitung ulang estimasi jarak tempuh.
     */
    public function endShift(User $user, ?float $lat, ?float $lng, ?string $notes = null): ?SalesShift
    {
        $shift = $this->activeShiftForUser($user);
        if (!$shift) {
            return null;
        }

        $cleanNotes = trim((string) $notes);

        $this->recordEvent(
            user: $user,
            eventType: SalesTimelineEvent::TYPE_SHIFT_END,
            title: 'Akhiri Perjalanan',
            description: $cleanNotes !== '' ? $cleanNotes : 'Sesi perjalanan lapangan selesai.',
            storeId: null,
            amount: null,
            latitude: $lat,
            longitude: $lng,
            isDeviation: false,
            meta: null,
            shift: $shift,
        );

        $distanceKm = $this->computeShiftDistanceKm($shift);

        $shift->update([
            'status' => 'ended',
            'ended_at' => now(),
            'end_latitude' => $lat,
            'end_longitude' => $lng,
            'total_distance_km' => $distanceKm,
            'notes' => $cleanNotes !== '' ? mb_substr($cleanNotes, 0, 255) : $shift->notes,
        ]);

        return $shift->fresh();
    }

    /**
     * Mencatat titik lokasi berkala (GPS breadcrumb). Ping otomatis dilewati jika
     * jarak perpindahan kurang dari 30 meter dari titik sebelumnya.
     *
     * @return array{recorded: bool, skipped_reason: ?string, event: ?SalesTimelineEvent, distance_meters: ?float}
     */
    public function recordPing(
        User $user,
        float $lat,
        float $lng,
        ?string $notes = null,
        bool $force = false
    ): array {
        $shift = $this->activeShiftForUser($user);
        if (!$shift) {
            return [
                'recorded' => false,
                'skipped_reason' => 'no_active_shift',
                'event' => null,
                'distance_meters' => null,
            ];
        }

        $lastPoint = SalesTimelineEvent::where('sales_shift_id', $shift->id)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->latest('recorded_at')
            ->latest('id')
            ->first();

        $distanceFromLast = null;
        if ($lastPoint) {
            $distanceFromLast = $this->haversineMeters(
                (float) $lastPoint->latitude,
                (float) $lastPoint->longitude,
                $lat,
                $lng
            );

            if (!$force && $distanceFromLast < self::MIN_PING_DISTANCE_METERS) {
                return [
                    'recorded' => false,
                    'skipped_reason' => 'below_min_distance',
                    'event' => null,
                    'distance_meters' => round($distanceFromLast, 2),
                ];
            }
        }

        $cleanNotes = trim((string) $notes);
        $description = $cleanNotes !== ''
            ? $cleanNotes
            : ($force ? 'Posisi dicatat manual oleh sales.' : 'Pembaruan lokasi otomatis saat perjalanan aktif.');

        $event = $this->recordEvent(
            user: $user,
            eventType: SalesTimelineEvent::TYPE_LOCATION_PING,
            title: $force ? 'Catat Posisi Manual' : 'Pembaruan Posisi',
            description: $description,
            storeId: null,
            amount: null,
            latitude: $lat,
            longitude: $lng,
            isDeviation: false,
            meta: [
                'source' => $force ? 'manual' : 'auto',
                'delta_meters' => $distanceFromLast !== null ? round($distanceFromLast, 1) : null,
            ],
            shift: $shift,
        );

        return [
            'recorded' => $event !== null,
            'skipped_reason' => null,
            'event' => $event,
            'distance_meters' => $distanceFromLast !== null ? round($distanceFromLast, 2) : null,
        ];
    }

    /**
     * Pencatatan event otomatis dari controller bisnis.
     * Dibungkus try/catch agar pencatatan linimasa tidak pernah menggagalkan transaksi inti.
     */
    public function recordEvent(
        User $user,
        string $eventType,
        string $title,
        ?string $description = null,
        ?int $storeId = null,
        ?float $amount = null,
        ?float $latitude = null,
        ?float $longitude = null,
        bool $isDeviation = false,
        ?array $meta = null,
        ?SalesShift $shift = null,
    ): ?SalesTimelineEvent {
        try {
            $activeShift = $shift ?? $this->activeShiftForUser($user);

            $event = SalesTimelineEvent::create([
                'user_id' => $user->id,
                'sales_shift_id' => $activeShift?->id,
                'store_id' => $storeId,
                'event_type' => $eventType,
                'title' => mb_substr($title, 0, 160),
                'description' => $description !== null ? trim($description) : null,
                'amount' => $amount !== null ? round($amount, 2) : null,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'is_deviation' => $isDeviation,
                'recorded_at' => now(),
                'meta' => $meta,
            ]);

            if ($activeShift && $latitude !== null && $longitude !== null) {
                $distanceKm = $this->computeShiftDistanceKm($activeShift);
                $activeShift->update(['total_distance_km' => $distanceKm]);
            }

            return $event;
        } catch (\Throwable $e) {
            error_log('M21 SalesTimeline recordEvent error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Mengambil linimasa lengkap satu sales untuk satu tanggal (WIB).
     */
    public function getDailyTimeline(User $sales, string $dateJakarta): array
    {
        $date = $this->parseDateJakarta($dateJakarta);
        $startUtc = Carbon::createFromFormat('Y-m-d', $date, VisitScheduleService::TIMEZONE)->startOfDay()->utc();
        $endUtc = Carbon::createFromFormat('Y-m-d', $date, VisitScheduleService::TIMEZONE)->endOfDay()->utc();

        $shift = SalesShift::where('user_id', $sales->id)
            ->whereDate('shift_date', $date)
            ->latest('started_at')
            ->first();

        $events = SalesTimelineEvent::with('store:id,store_code,store_name,district')
            ->where('user_id', $sales->id)
            ->whereBetween('recorded_at', [$startUtc, $endUtc])
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get();

        $routePoints = [];
        $sequence = 0;
        $lastLocation = null;

        foreach ($events as $event) {
            if ($event->hasCoordinates()) {
                $sequence++;
                $localTime = $event->recorded_at?->copy()->timezone(VisitScheduleService::TIMEZONE);
                $point = [
                    'sequence' => $sequence,
                    'event_id' => $event->id,
                    'event_type' => $event->event_type,
                    'type_label' => $event->typeLabel(),
                    'title' => $event->title,
                    'store_name' => $event->store?->store_name,
                    'store_code' => $event->store?->store_code,
                    'amount' => $event->amount !== null ? (float) $event->amount : null,
                    'is_deviation' => (bool) $event->is_deviation,
                    'latitude' => (float) $event->latitude,
                    'longitude' => (float) $event->longitude,
                    'recorded_at' => $event->recorded_at?->toISOString(),
                    'time_label' => $localTime?->format('H:i') ?? '',
                ];
                $routePoints[] = $point;
                $lastLocation = $point;
            }
        }

        $distanceKm = $shift && (float) $shift->total_distance_km > 0
            ? (float) $shift->total_distance_km
            : $this->computeEventsDistanceKm($events);

        $visitCount = $events->whereIn('event_type', [
            SalesTimelineEvent::TYPE_CHECKIN,
            SalesTimelineEvent::TYPE_DEVIATION_CHECKIN,
        ])->count();
        $deviationCount = $events->where('event_type', SalesTimelineEvent::TYPE_DEVIATION_CHECKIN)->count();
        $checkinCancelCount = $events->where('event_type', SalesTimelineEvent::TYPE_CHECKIN_CANCEL)->count();
        $orderEvents = $events->where('event_type', SalesTimelineEvent::TYPE_ORDER);
        $paymentCount = $events->where('event_type', SalesTimelineEvent::TYPE_PAYMENT)->count();
        $returnCount = $events->where('event_type', SalesTimelineEvent::TYPE_RETURN)->count();
        $newStoreCount = $events->where('event_type', SalesTimelineEvent::TYPE_NEW_STORE)->count();
        $pingCount = $events->where('event_type', SalesTimelineEvent::TYPE_LOCATION_PING)->count();

        $formattedEvents = $events->map(function (SalesTimelineEvent $event) {
            $localTime = $event->recorded_at?->copy()->timezone(VisitScheduleService::TIMEZONE);
            return [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'type_label' => $event->typeLabel(),
                'title' => $event->title,
                'description' => $event->description,
                'store_id' => $event->store_id,
                'store_name' => $event->store?->store_name,
                'store_code' => $event->store?->store_code,
                'store_district' => $event->store?->district,
                'amount' => $event->amount !== null ? (float) $event->amount : null,
                'latitude' => $event->latitude !== null ? (float) $event->latitude : null,
                'longitude' => $event->longitude !== null ? (float) $event->longitude : null,
                'is_deviation' => (bool) $event->is_deviation,
                'recorded_at' => $event->recorded_at?->toISOString(),
                'time_label' => $localTime?->format('H:i') ?? '',
                'meta' => $event->meta,
            ];
        })->values()->all();

        $lastEvent = $events->last();

        return [
            'date' => $date,
            'sales' => [
                'id' => $sales->id,
                'name' => $sales->name,
                'username' => $sales->username,
            ],
            'shift' => $shift ? [
                'id' => $shift->id,
                'shift_date' => $shift->shift_date?->toDateString() ?? $date,
                'status' => $shift->status,
                'started_at' => $shift->started_at?->toISOString(),
                'started_time_label' => $shift->started_at?->copy()->timezone(VisitScheduleService::TIMEZONE)->format('H:i'),
                'ended_at' => $shift->ended_at?->toISOString(),
                'ended_time_label' => $shift->ended_at?->copy()->timezone(VisitScheduleService::TIMEZONE)->format('H:i'),
                'total_distance_km' => round($distanceKm, 2),
                'notes' => $shift->notes,
            ] : null,
            'summary' => [
                'event_count' => $events->count(),
                'visit_count' => $visitCount,
                'deviation_count' => $deviationCount,
                'checkin_cancel_count' => $checkinCancelCount,
                'order_count' => $orderEvents->count(),
                'order_value' => (float) $orderEvents->sum(fn ($e) => (float) ($e->amount ?? 0)),
                'payment_count' => $paymentCount,
                'return_count' => $returnCount,
                'new_store_count' => $newStoreCount,
                'ping_count' => $pingCount,
                'total_distance_km' => round($distanceKm, 2),
                'shift_status' => $shift?->status ?? 'none',
                'last_seen_at' => $lastEvent?->recorded_at?->toISOString(),
                'last_seen_label' => $lastEvent?->recorded_at?->copy()->timezone(VisitScheduleService::TIMEZONE)->format('H:i'),
                'work_hours_label' => self::WORK_HOURS_LABEL,
                'is_within_work_hours' => $this->isWithinWorkHours(),
                'anomalies' => $this->computeAnomalies($events, $shift, $date),
            ],
            'events' => $formattedEvents,
            'route_points' => $routePoints,
            'last_location' => $lastLocation,
        ];
    }

    /**
     * Ringkasan seluruh tim sales aktif pada satu tanggal (WIB) untuk Web Admin.
     */
    public function getTeamSummary(string $dateJakarta): array
    {
        $date = $this->parseDateJakarta($dateJakarta);
        $startUtc = Carbon::createFromFormat('Y-m-d', $date, VisitScheduleService::TIMEZONE)->startOfDay()->utc();
        $endUtc = Carbon::createFromFormat('Y-m-d', $date, VisitScheduleService::TIMEZONE)->endOfDay()->utc();

        $salesUsers = User::where('role', 'sales')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        $shiftsByUser = SalesShift::whereDate('shift_date', $date)
            ->orderByDesc('started_at')
            ->get()
            ->groupBy('user_id');

        $eventsByUser = SalesTimelineEvent::with('store:id,store_name,store_code')
            ->whereBetween('recorded_at', [$startUtc, $endUtc])
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->groupBy('user_id');

        $rows = [];
        $activeShiftCount = 0;
        $totalVisits = 0;
        $totalDeviations = 0;
        $totalOrders = 0;
        $totalOrderValue = 0.0;
        $totalDistanceKm = 0.0;
        $anomalySalesCount = 0;

        foreach ($salesUsers as $sales) {
            $shift = $shiftsByUser->get($sales->id)?->first();
            $events = $eventsByUser->get($sales->id) ?? collect();

            $visitCount = $events->whereIn('event_type', [
                SalesTimelineEvent::TYPE_CHECKIN,
                SalesTimelineEvent::TYPE_DEVIATION_CHECKIN,
            ])->count();
            $deviationCount = $events->where('event_type', SalesTimelineEvent::TYPE_DEVIATION_CHECKIN)->count();
            $orderEvents = $events->where('event_type', SalesTimelineEvent::TYPE_ORDER);
            $orderCount = $orderEvents->count();
            $orderValue = (float) $orderEvents->sum(fn ($e) => (float) ($e->amount ?? 0));
            $distanceKm = $shift && (float) $shift->total_distance_km > 0
                ? (float) $shift->total_distance_km
                : $this->computeEventsDistanceKm($events);

            $lastEventWithCoord = $events->filter(fn (SalesTimelineEvent $e) => $e->hasCoordinates())->last();
            $lastEvent = $events->last();
            $anomalies = $this->computeAnomalies($events, $shift, $date);

            if ($shift?->status === 'active') {
                $activeShiftCount++;
            }
            if (!empty($anomalies['alerts'])) {
                $anomalySalesCount++;
            }
            $totalVisits += $visitCount;
            $totalDeviations += $deviationCount;
            $totalOrders += $orderCount;
            $totalOrderValue += $orderValue;
            $totalDistanceKm += $distanceKm;

            $rows[] = [
                'sales_id' => $sales->id,
                'name' => $sales->name,
                'username' => $sales->username,
                'shift_status' => $shift?->status ?? 'none',
                'started_time_label' => $shift?->started_at?->copy()->timezone(VisitScheduleService::TIMEZONE)->format('H:i'),
                'ended_time_label' => $shift?->ended_at?->copy()->timezone(VisitScheduleService::TIMEZONE)->format('H:i'),
                'event_count' => $events->count(),
                'visit_count' => $visitCount,
                'deviation_count' => $deviationCount,
                'order_count' => $orderCount,
                'order_value' => $orderValue,
                'total_distance_km' => round($distanceKm, 2),
                'last_event_title' => $lastEvent?->title,
                'last_store_name' => $lastEvent?->store?->store_name,
                'last_seen_label' => $lastEvent?->recorded_at?->copy()->timezone(VisitScheduleService::TIMEZONE)->format('H:i'),
                'last_latitude' => $lastEventWithCoord?->latitude,
                'last_longitude' => $lastEventWithCoord?->longitude,
                'anomalies' => $anomalies,
            ];
        }

        return [
            'date' => $date,
            'totals' => [
                'sales_count' => $salesUsers->count(),
                'active_shift_count' => $activeShiftCount,
                'anomaly_sales_count' => $anomalySalesCount,
                'total_visits' => $totalVisits,
                'total_deviations' => $totalDeviations,
                'total_orders' => $totalOrders,
                'total_order_value' => $totalOrderValue,
                'total_distance_km' => round($totalDistanceKm, 2),
            ],
            'rows' => $rows,
        ];
    }

    public function computeShiftDistanceKm(SalesShift $shift): float
    {
        $events = SalesTimelineEvent::where('sales_shift_id', $shift->id)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get(['latitude', 'longitude']);

        return $this->computeEventsDistanceKm($events);
    }

    public function computeEventsDistanceKm(Collection $events): float
    {
        $totalMeters = 0.0;
        $prevLat = null;
        $prevLng = null;

        foreach ($events as $event) {
            if ($event->latitude === null || $event->longitude === null) {
                continue;
            }
            $lat = (float) $event->latitude;
            $lng = (float) $event->longitude;

            if ($prevLat !== null && $prevLng !== null) {
                $step = $this->haversineMeters($prevLat, $prevLng, $lat, $lng);
                // Abaikan lompatan GPS tidak wajar (> 150 km dalam satu segmen)
                if ($step <= 150000.0) {
                    $totalMeters += $step;
                }
            }

            $prevLat = $lat;
            $prevLng = $lng;
        }

        return round($totalMeters / 1000.0, 2);
    }

    public function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000.0;
        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Menghitung indikator anomali faktual untuk membantu manajer memantau
     * kedisiplinan lapangan secara transparan (tanpa pelacakan diam-diam).
     *
     * @return array{
     *   no_gps_points: bool,
     *   idle_gap_minutes: int,
     *   has_long_idle: bool,
     *   has_deviations: bool,
     *   alerts: array<int, string>
     * }
     */
    private function computeAnomalies(Collection $events, ?SalesShift $shift, string $dateJakarta): array
    {
        $coordCount = $events->filter(fn (SalesTimelineEvent $e) => $e->hasCoordinates())->count();
        $hasActivity = $shift !== null || $events->isNotEmpty();
        $noGpsPoints = $hasActivity && $coordCount === 0;

        $deviationCount = $events->where('event_type', SalesTimelineEvent::TYPE_DEVIATION_CHECKIN)->count();
        $hasDeviations = $deviationCount > 0;

        $maxGapMinutes = 0;
        $orderedTimes = $events
            ->pluck('recorded_at')
            ->filter(fn ($dt) => $dt instanceof Carbon)
            ->sortBy(fn (Carbon $dt) => $dt->getTimestamp())
            ->values();

        for ($i = 1; $i < $orderedTimes->count(); $i++) {
            $gap = (int) $orderedTimes[$i - 1]->diffInMinutes($orderedTimes[$i]);
            if ($gap > $maxGapMinutes) {
                $maxGapMinutes = $gap;
            }
        }

        // Jika shift masih aktif hari ini pada jam kerja (08:30 - 18:00 WIB), hitung jeda sejak aktivitas terakhir
        $nowWib = Carbon::now(VisitScheduleService::TIMEZONE);
        if (
            $shift?->status === 'active'
            && $dateJakarta === $nowWib->toDateString()
            && $this->isWithinWorkHours($nowWib)
        ) {
            $lastRef = $orderedTimes->last() ?? $shift->started_at;
            if ($lastRef instanceof Carbon) {
                $currentGap = (int) $lastRef->copy()->timezone(VisitScheduleService::TIMEZONE)->diffInMinutes($nowWib);
                if ($currentGap > $maxGapMinutes) {
                    $maxGapMinutes = $currentGap;
                }
            }
        }

        $hasLongIdle = $maxGapMinutes >= 120;
        $alerts = [];
        if ($noGpsPoints) {
            $alerts[] = 'Belum ada GPS';
        }
        if ($hasLongIdle) {
            $alerts[] = 'Jeda ' . $maxGapMinutes . ' mnt';
        }
        if ($hasDeviations) {
            $alerts[] = $deviationCount . ' deviasi';
        }

        return [
            'no_gps_points' => $noGpsPoints,
            'idle_gap_minutes' => $maxGapMinutes,
            'has_long_idle' => $hasLongIdle,
            'has_deviations' => $hasDeviations,
            'alerts' => $alerts,
        ];
    }

    private function autoCloseShift(SalesShift $shift): void
    {
        $distanceKm = $this->computeShiftDistanceKm($shift);
        $shiftEndUtc = Carbon::createFromFormat(
            'Y-m-d',
            $shift->shift_date->toDateString(),
            VisitScheduleService::TIMEZONE
        )->setTime(self::WORK_END_HOUR, self::WORK_END_MINUTE, 0)->utc();

        $shift->update([
            'status' => 'auto_closed',
            'ended_at' => $shiftEndUtc,
            'total_distance_km' => $distanceKm,
        ]);
    }
}
