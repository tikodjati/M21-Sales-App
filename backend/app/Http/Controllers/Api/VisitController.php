<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\Visit;
use App\Services\SalesTimelineService;
use App\Services\VisitScheduleService;
use Illuminate\Http\Request;

class VisitController extends Controller
{
    /**
     * Check-in kunjungan lapangan dengan validasi radius GPS (BR-03: Max 100 meter)
     * Mendukung pencatatan kunjungan Deviasi (di luar jadwal harian).
     */
    public function checkIn(Request $request, VisitScheduleService $scheduleService)
    {
        $currentUser = $request->user();

        $validated = $request->validate([
            'store_id' => 'required|exists:stores,id',
            'checkin_latitude' => 'required|numeric|between:-90,90',
            'checkin_longitude' => 'required|numeric|between:-180,180',
            'is_deviation' => 'nullable|boolean',
            'deviation_reason' => 'nullable|string|max:255',
        ]);

        $store = Store::findOrFail($validated['store_id']);

        // BR-01: Verifikasi hak kepemilikan toko
        if ((int) $store->user_id !== (int) $currentUser->id && !$currentUser->isAdmin()) {
            return response()->json([
                'message' => 'Akses ditolak. Toko ini merupakan teritori eksklusif milik sales lain.',
            ], 403);
        }

        if (!$store->hasCoordinates()) {
            return response()->json([
                'message' => 'Koordinat GPS toko ini belum diatur. Hubungi admin untuk melengkapi titik lokasi terlebih dahulu.',
            ], 422);
        }

        // Hitung jarak menggunakan formula Haversine
        $distance = $this->calculateHaversineDistance(
            (float) $validated['checkin_latitude'],
            (float) $validated['checkin_longitude'],
            (float) $store->latitude,
            (float) $store->longitude
        );

        // BR-03: Maksimal toleransi radius 100 meter
        if ($distance > 100.0) {
            return response()->json([
                'message' => 'Check-in gagal! Anda berada ' . round($distance, 1) . ' meter dari koordinat toko. Batas toleransi maksimal adalah 100 meter.',
                'distance_meters' => round($distance, 2),
            ], 422);
        }

        $isOutsideSchedule = $store->visit_schedule !== null
            && !$scheduleService->isScheduledToday($store->visit_schedule);
        $isDeviation = (bool) ($validated['is_deviation'] ?? false) || $isOutsideSchedule;
        $deviationReason = $isDeviation
            ? (trim((string) ($validated['deviation_reason'] ?? '')) ?: 'Kunjungan deviasi di luar jadwal')
            : null;

        $visit = Visit::create([
            'user_id' => $currentUser->id,
            'store_id' => $store->id,
            'checkin_latitude' => $validated['checkin_latitude'],
            'checkin_longitude' => $validated['checkin_longitude'],
            'distance_meters' => round($distance, 2),
            'status' => 'valid',
            'is_deviation' => $isDeviation,
            'deviation_reason' => $deviationReason,
            'checkin_time' => now(),
        ]);

        app(SalesTimelineService::class)->recordEvent(
            user: $currentUser,
            eventType: $isDeviation ? 'deviation_checkin' : 'checkin',
            title: ($isDeviation ? 'Check-in Deviasi di ' : 'Check-in di ') . $store->store_name,
            description: $isDeviation
                ? 'Alasan: ' . $deviationReason . ' (jarak ' . round($distance, 0) . ' m)'
                : 'Check-in valid dalam radius ' . round($distance, 0) . ' m dari koordinat toko.',
            storeId: $store->id,
            latitude: (float) $validated['checkin_latitude'],
            longitude: (float) $validated['checkin_longitude'],
            isDeviation: $isDeviation,
            meta: ['visit_id' => $visit->id, 'distance_meters' => round($distance, 2)],
        );

        return response()->json([
            'message' => $isDeviation
                ? 'Check-in kunjungan deviasi berhasil diverifikasi.'
                : 'Check-in kunjungan berhasil diverifikasi.',
            'visit_id' => $visit->id,
            'distance_meters' => round($distance, 2),
            'is_deviation' => $isDeviation,
            'deviation_reason' => $deviationReason,
        ], 200);
    }

    /**
     * Membatalkan sesi check-in kunjungan aktif sebelum ada pesanan aktif
     */
    public function cancel($id, Request $request)
    {
        $currentUser = $request->user();
        $visit = Visit::findOrFail($id);

        if ((int) $visit->user_id !== (int) $currentUser->id && !$currentUser->isAdmin()) {
            return response()->json([
                'message' => 'Anda tidak memiliki hak untuk membatalkan kunjungan ini.',
            ], 403);
        }

        if ($visit->order()->where('order_status', '!=', 'cancelled')->exists()) {
            return response()->json([
                'message' => 'Kunjungan ini sudah memiliki pesanan aktif dan tidak dapat dibatalkan.',
            ], 422);
        }

        $visit->update([
            'status' => 'invalid',
        ]);

        $store = $visit->store;
        app(SalesTimelineService::class)->recordEvent(
            user: $currentUser,
            eventType: 'checkin_cancel',
            title: 'Batal Check-in ' . ($store?->store_name ?? 'Toko'),
            description: 'Sesi kunjungan dibatalkan sebelum ada pesanan aktif.',
            storeId: $visit->store_id,
            latitude: $visit->checkin_latitude !== null ? (float) $visit->checkin_latitude : null,
            longitude: $visit->checkin_longitude !== null ? (float) $visit->checkin_longitude : null,
            meta: ['visit_id' => $visit->id],
        );

        return response()->json([
            'message' => 'Check-in kunjungan berhasil dibatalkan.',
        ], 200);
    }

    /**
     * Helper kalkulasi jarak Haversine (dalam satuan meter)
     */
    private function calculateHaversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // Radius bumi dalam meter

        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
