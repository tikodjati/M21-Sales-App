<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Models\Visit;
use App\Services\StoreProductHistoryService;
use App\Services\StoreProductRecommendationService;
use App\Services\VisitScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function index(Request $request, VisitScheduleService $scheduleService)
    {
        $search = trim((string) $request->query('q', ''));
        $salesId = $request->query('sales_id');
        $scheduleFilter = trim((string) $request->query('schedule', ''));
        $scheduleMeta = $scheduleService->meta();

        $query = Store::with(['user', 'orders.payment', 'orders.returns'])->orderBy('store_name');

        if (!empty($salesId)) {
            $query->where('user_id', (int) $salesId);
        }

        if ($scheduleFilter === 'today') {
            if ($scheduleMeta['schedule_code'] === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('visit_schedule', $scheduleMeta['schedule_code']);
            }
        } elseif ($scheduleFilter === 'unscheduled') {
            $query->where(function ($sq) {
                $sq->whereNull('visit_schedule')->orWhere('visit_schedule', '');
            });
        } elseif ($scheduleFilter !== '' && in_array(strtoupper($scheduleFilter), VisitScheduleService::ALL_SCHEDULES, true)) {
            $query->where('visit_schedule', strtoupper($scheduleFilter));
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(store_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(owner_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(store_code, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(district, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(phone_number, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(address) LIKE ?', [$pattern]);
            });
        }

        $stores = $query->paginate(20)->withQueryString();
        $salesUsers = User::where('role', 'sales')->orderBy('name')->get();
        $allSchedules = VisitScheduleService::ALL_SCHEDULES;

        $storeIds = $stores->getCollection()->pluck('id')->all();
        $todayCheckIns = [];
        if (!empty($storeIds)) {
            $todayStartUtc = Carbon::createFromFormat('Y-m-d', $scheduleMeta['date'], VisitScheduleService::TIMEZONE)
                ->startOfDay()
                ->utc();
            $todayEndUtc = Carbon::createFromFormat('Y-m-d', $scheduleMeta['date'], VisitScheduleService::TIMEZONE)
                ->endOfDay()
                ->utc();

            $visitGroups = Visit::query()
                ->where('status', 'valid')
                ->whereIn('store_id', $storeIds)
                ->whereBetween('checkin_time', [$todayStartUtc, $todayEndUtc])
                ->orderByDesc('checkin_time')
                ->get(['store_id', 'checkin_time', 'is_deviation'])
                ->groupBy('store_id');

            foreach ($visitGroups as $sid => $visits) {
                $latest = $visits->first();
                $todayCheckIns[(int) $sid] = [
                    'time' => $latest->checkin_time
                        ? $latest->checkin_time->copy()->timezone(VisitScheduleService::TIMEZONE)->format('H:i')
                        : '',
                    'is_deviation' => (bool) $latest->is_deviation,
                    'count' => $visits->count(),
                ];
            }
        }

        return view('admin.stores.index', compact(
            'stores',
            'salesUsers',
            'search',
            'salesId',
            'scheduleFilter',
            'scheduleMeta',
            'allSchedules',
            'todayCheckIns'
        ));
    }

    public function show(
        Request $request,
        Store $store,
        StoreProductHistoryService $historyService,
        StoreProductRecommendationService $recommendationService
    ) {
        $store->load(['user', 'orders.payment', 'orders.returns']);

        $period = (string) $request->query('period', 'all');
        $search = trim((string) $request->query('q', ''));
        $history = $historyService->getForStore($store, $period, $search);
        $recResult = $recommendationService->getForStore($store, 6);

        $unpaidTotal = 0.0;
        $hasOverdue = false;
        foreach ($store->orders as $ord) {
            if ($ord->order_status === 'cancelled') {
                continue;
            }
            $rem = $ord->remainingAmount();
            if ($rem > 0.01) {
                $unpaidTotal += $rem;
                if ($ord->isOverdue()) {
                    $hasOverdue = true;
                }
            }
        }

        return view('admin.stores.show', [
            'store' => $store,
            'period' => $history['period'],
            'search' => $search,
            'summary' => $history['summary'],
            'products' => $history['products'],
            'recentTransactions' => $history['recent_transactions'],
            'recommendations' => $recResult['recommendations'],
            'recommendationMeta' => $recResult['meta'],
            'unpaidTotal' => round($unpaidTotal, 2),
            'hasOverdue' => $hasOverdue,
        ]);
    }

    public function edit(Store $store)
    {
        $salesUsers = User::where('role', 'sales')->orderBy('name')->get();
        $allSchedules = VisitScheduleService::ALL_SCHEDULES;

        return view('admin.stores.edit', compact('store', 'salesUsers', 'allSchedules'));
    }

    public function update(Request $request, Store $store, VisitScheduleService $scheduleService)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'store_code' => 'nullable|string|max:40|unique:stores,store_code,' . $store->id,
            'store_name' => 'required|string|max:160',
            'owner_name' => 'required|string|max:160',
            'phone_number' => 'nullable|string|max:40|unique:stores,phone_number,' . $store->id,
            'address' => 'required|string|max:1000',
            'district' => 'nullable|string|max:120',
            'maps_url' => 'nullable|string|max:1000',
            'visit_schedule' => 'nullable|string|max:32',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ], [
            'phone_number.unique' => 'Nomor telepon sudah digunakan oleh toko lain.',
            'store_code.unique' => 'Kode toko sudah digunakan oleh toko lain.',
        ]);

        $validated['store_code'] = isset($validated['store_code']) && trim($validated['store_code']) !== ''
            ? strtoupper(trim($validated['store_code']))
            : ($store->store_code ?: Store::generateNextStoreCode());
        $validated['phone_number'] = isset($validated['phone_number']) && trim($validated['phone_number']) !== ''
            ? trim($validated['phone_number'])
            : null;
        $validated['district'] = isset($validated['district']) && trim($validated['district']) !== ''
            ? trim($validated['district'])
            : null;
        $validated['maps_url'] = isset($validated['maps_url']) && trim($validated['maps_url']) !== ''
            ? trim($validated['maps_url'])
            : null;
        $validated['visit_schedule'] = $scheduleService->normalizeSchedule($validated['visit_schedule'] ?? null);

        $store->update($validated);

        return redirect()
            ->route('admin.stores.index')
            ->with('success', 'Data toko "' . $store->store_name . '" berhasil diperbarui.');
    }
}
