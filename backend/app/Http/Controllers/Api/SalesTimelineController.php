<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SalesTimelineService;
use Illuminate\Http\Request;

class SalesTimelineController extends Controller
{
    public function index(Request $request, SalesTimelineService $service)
    {
        $currentUser = $request->user();
        $date = $service->parseDateJakarta($request->query('date'));

        $targetUser = $currentUser;
        if ($request->filled('user_id')) {
            $requestedId = (int) $request->query('user_id');
            if ($requestedId !== (int) $currentUser->id) {
                if (!$currentUser->isAdmin()) {
                    return response()->json([
                        'message' => 'Akses ditolak. Anda hanya dapat melihat linimasa perjalanan Anda sendiri.',
                    ], 403);
                }
                $targetUser = User::findOrFail($requestedId);
            }
        }

        // Pastikan status shift aktif hari ini selalu tersinkronisasi (auto-close shift hari sebelumnya)
        if ((int) $targetUser->id === (int) $currentUser->id) {
            $service->activeShiftForUser($targetUser);
        }

        $timeline = $service->getDailyTimeline($targetUser, $date);
        $activeShift = $service->activeShiftForUser($targetUser);

        return response()->json([
            'active_shift' => $activeShift ? [
                'id' => $activeShift->id,
                'shift_date' => $activeShift->shift_date?->toDateString(),
                'status' => $activeShift->status,
                'started_at' => $activeShift->started_at?->toISOString(),
                'total_distance_km' => (float) $activeShift->total_distance_km,
            ] : null,
            'data' => $timeline,
        ]);
    }

    public function startShift(Request $request, SalesTimelineService $service)
    {
        $currentUser = $request->user();

        $validated = $request->validate([
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'notes' => 'nullable|string|max:255',
        ]);

        $result = $service->startShift(
            user: $currentUser,
            lat: isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            lng: isset($validated['longitude']) ? (float) $validated['longitude'] : null,
            notes: $validated['notes'] ?? null,
        );

        $shift = $result['shift'];
        $alreadyActive = $result['already_active'];

        return response()->json([
            'message' => $alreadyActive
                ? 'Sesi perjalanan Anda hari ini sudah aktif.'
                : 'Sesi perjalanan lapangan dimulai. Semangat bekerja!',
            'already_active' => $alreadyActive,
            'shift' => [
                'id' => $shift->id,
                'shift_date' => $shift->shift_date?->toDateString(),
                'status' => $shift->status,
                'started_at' => $shift->started_at?->toISOString(),
                'ended_at' => $shift->ended_at?->toISOString(),
                'total_distance_km' => (float) $shift->total_distance_km,
                'notes' => $shift->notes,
            ],
        ], $alreadyActive ? 200 : 201);
    }

    public function endShift(Request $request, SalesTimelineService $service)
    {
        $currentUser = $request->user();

        $validated = $request->validate([
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'notes' => 'nullable|string|max:255',
        ]);

        $shift = $service->endShift(
            user: $currentUser,
            lat: isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            lng: isset($validated['longitude']) ? (float) $validated['longitude'] : null,
            notes: $validated['notes'] ?? null,
        );

        if (!$shift) {
            return response()->json([
                'message' => 'Tidak ada sesi perjalanan aktif untuk diakhiri.',
            ], 422);
        }

        return response()->json([
            'message' => 'Sesi perjalanan hari ini berhasil diakhiri.',
            'shift' => [
                'id' => $shift->id,
                'shift_date' => $shift->shift_date?->toDateString(),
                'status' => $shift->status,
                'started_at' => $shift->started_at?->toISOString(),
                'ended_at' => $shift->ended_at?->toISOString(),
                'total_distance_km' => (float) $shift->total_distance_km,
                'notes' => $shift->notes,
            ],
        ]);
    }

    public function ping(Request $request, SalesTimelineService $service)
    {
        $currentUser = $request->user();

        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'notes' => 'nullable|string|max:255',
            'force' => 'nullable|boolean',
        ]);

        $result = $service->recordPing(
            user: $currentUser,
            lat: (float) $validated['latitude'],
            lng: (float) $validated['longitude'],
            notes: $validated['notes'] ?? null,
            force: (bool) ($validated['force'] ?? false),
        );

        if ($result['skipped_reason'] === 'no_active_shift') {
            return response()->json([
                'message' => 'Mulai perjalanan terlebih dahulu sebelum mencatat posisi.',
                'recorded' => false,
                'skipped_reason' => 'no_active_shift',
            ], 422);
        }

        return response()->json([
            'message' => $result['recorded']
                ? 'Titik lokasi berhasil dicatat ke linimasa.'
                : 'Perpindahan kurang dari 30 meter, titik dilewati.',
            'recorded' => $result['recorded'],
            'skipped_reason' => $result['skipped_reason'],
            'distance_meters' => $result['distance_meters'],
        ]);
    }
}
