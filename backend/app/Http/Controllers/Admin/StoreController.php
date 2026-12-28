<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Services\StoreProductHistoryService;
use App\Services\StoreProductRecommendationService;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $salesId = $request->query('sales_id');

        $query = Store::with(['user', 'orders.payment', 'orders.returns'])->orderBy('store_name');

        if (!empty($salesId)) {
            $query->where('user_id', (int) $salesId);
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(store_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(owner_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(phone_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(address) LIKE ?', [$pattern]);
            });
        }

        $stores = $query->paginate(15)->withQueryString();
        $salesUsers = User::where('role', 'sales')->orderBy('name')->get();

        return view('admin.stores.index', compact('stores', 'salesUsers', 'search', 'salesId'));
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

        return view('admin.stores.edit', compact('store', 'salesUsers'));
    }

    public function update(Request $request, Store $store)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'store_name' => 'required|string|max:160',
            'owner_name' => 'required|string|max:160',
            'phone_number' => 'required|string|max:40|unique:stores,phone_number,' . $store->id,
            'address' => 'required|string|max:1000',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ], [
            'phone_number.unique' => 'Nomor telepon sudah digunakan oleh toko lain.',
        ]);

        $store->update($validated);

        return redirect()
            ->route('admin.stores.index')
            ->with('success', 'Data toko "' . $store->store_name . '" berhasil diperbarui.');
    }
}
