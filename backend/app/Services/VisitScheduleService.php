<?php

namespace App\Services;

use Carbon\Carbon;

class VisitScheduleService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const DAY_NAMES = [
        1 => 'SENIN',
        2 => 'SELASA',
        3 => 'RABU',
        4 => 'KAMIS',
        5 => 'JUMAT',
        6 => 'SABTU',
        7 => 'MINGGU',
    ];

    public const ALL_SCHEDULES = [
        'SENIN 13',
        'SELASA 13',
        'RABU 13',
        'KAMIS 13',
        'JUMAT 13',
        'SABTU 13',
        'SENIN 24',
        'SELASA 24',
        'RABU 24',
        'KAMIS 24',
        'JUMAT 24',
        'SABTU 24',
    ];

    public const DEVIATION_REASONS = [
        'Permintaan order mendadak dari toko',
        'Penagihan piutang / jatuh tempo',
        'Susulan kunjungan sebelumnya',
        'Penanganan retur / komplain',
        'Lainnya',
    ];

    public function nowJakarta(?Carbon $reference = null): Carbon
    {
        return $reference
            ? $reference->copy()->timezone(self::TIMEZONE)
            : Carbon::now(self::TIMEZONE);
    }

    public function weekOfMonth(Carbon $date): int
    {
        $local = $this->nowJakarta($date);
        return (int) ceil($local->day / 7);
    }

    /**
     * Jangkar siklus 2 mingguan kontinu (berpindah setiap Senin, tidak reset di akhir bulan):
     * Pekan yang dimulai Senin 28 Desember 2026 = siklus "24".
     * Sehingga: Rab 30 Des = RABU 24, Kam 31 Des = KAMIS 24, Jum 1 Jan = JUMAT 24,
     * Sab 2 Jan = SABTU 24, dan Sen 4 Jan 2027 = SENIN 13.
     */
    public const CYCLE_24_ANCHOR_MONDAY = '2026-12-28';

    public function cycleForDate(?Carbon $reference = null): string
    {
        $local = $this->nowJakarta($reference);
        $weekStart = $local->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $anchor = Carbon::createFromFormat('Y-m-d', self::CYCLE_24_ANCHOR_MONDAY, self::TIMEZONE)->startOfDay();
        $diffDays = (int) round($anchor->diffInDays($weekStart, false));
        $weeksSinceAnchor = (int) floor($diffDays / 7);

        return (abs($weeksSinceAnchor) % 2 === 0) ? '24' : '13';
    }

    public function todayScheduleCode(?Carbon $reference = null): ?string
    {
        $local = $this->nowJakarta($reference);
        $isoDay = (int) $local->dayOfWeekIso; // 1 = Senin .. 7 = Minggu
        if ($isoDay === 7) {
            return null;
        }
        $dayName = self::DAY_NAMES[$isoDay];
        $cycle = $this->cycleForDate($local);
        return "{$dayName} {$cycle}";
    }

    public function normalizeSchedule(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $clean = strtoupper(trim((string) preg_replace('/\s+/', ' ', $raw)));
        if ($clean === '' || $clean === '0' || $clean === '-' || $clean === 'NON AKTIF') {
            return null;
        }
        return in_array($clean, self::ALL_SCHEDULES, true) ? $clean : $clean;
    }

    public function isScheduledToday(?string $schedule, ?Carbon $reference = null): bool
    {
        $todayCode = $this->todayScheduleCode($reference);
        if ($todayCode === null) {
            return false;
        }
        $normalized = $this->normalizeSchedule($schedule);
        return $normalized !== null && $normalized === $todayCode;
    }

    /**
     * Ringkasan jadwal hari ini untuk dikirim ke aplikasi mobile dan Web Admin.
     *
     * @return array{
     *   date: string,
     *   day_label: string,
     *   week_of_month: int,
     *   cycle: string,
     *   schedule_code: ?string,
     *   is_sunday: bool
     * }
     */
    public function meta(?Carbon $reference = null): array
    {
        $local = $this->nowJakarta($reference);
        $isoDay = (int) $local->dayOfWeekIso;
        $week = $this->weekOfMonth($local);
        $cycle = $this->cycleForDate($local);
        $dayName = self::DAY_NAMES[$isoDay];
        $code = $isoDay === 7 ? null : "{$dayName} {$cycle}";

        return [
            'date' => $local->toDateString(),
            'day_label' => ucfirst(strtolower($dayName)),
            'week_of_month' => $week,
            'cycle' => $cycle,
            'schedule_code' => $code,
            'is_sunday' => $isoDay === 7,
        ];
    }
}
