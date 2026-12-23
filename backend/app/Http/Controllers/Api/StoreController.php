<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class StoreController extends Controller
{
    /**
     * Tampilkan seluruh toko (Toko milik sales + Toko sales lain untuk visualisasi teritori)
     */
    public function index(Request $request)
    {
        $currentUser = $request->user();

        $stores = Store::with('user:id,name,username')
            ->latest()
            ->get()
            ->map(function ($store) use ($currentUser) {
                $isMine = ((int) $store->user_id === (int) $currentUser->id);
                $canSeeFullContact = $isMine || $currentUser->isAdmin();

                return [
                    'id' => $store->id,
                    'user_id' => (int) $store->user_id,
                    'sales_name' => $store->user?->name ?? 'Sales Lain',
                    'store_name' => $store->store_name,
                    'owner_name' => $store->owner_name,
                    'phone_number' => $canSeeFullContact ? $store->phone_number : $this->maskPhoneNumber($store->phone_number),
                    'address' => $store->address,
                    'latitude' => (float) $store->latitude,
                    'longitude' => (float) $store->longitude,
                    'store_image_url' => $store->store_image_url
                        ? (str_starts_with($store->store_image_url, 'data:') || str_starts_with($store->store_image_url, 'http')
                            ? $store->store_image_url
                            : url('storage/' . $store->store_image_url))
                        : null,
                    'is_my_store' => $isMine,
                    'created_at' => $store->created_at,
                ];
            });

        return response()->json([
            'data' => $stores,
        ]);
    }

    /**
     * Pendaftaran toko baru oleh sales (dengan upload foto & validasi no. HP unik BR-02)
     */
    public function store(Request $request)
    {
        $currentUser = $request->user();

        $validated = $request->validate([
            'store_name' => 'required|string|max:255',
            'owner_name' => 'required|string|max:255',
            'phone_number' => 'required|string|unique:stores,phone_number',
            'address' => 'required|string|max:1000',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'store_image' => 'nullable|image|max:5120', // maks 5MB
        ], [
            'phone_number.unique' => 'Nomor telepon toko sudah terdaftar di sistem. Toko ini telah dikelola oleh sales lain.',
        ]);

        $imagePath = null;
        if ($request->hasFile('store_image')) {
            $file = $request->file('store_image');
            if (getenv('VERCEL') || env('VERCEL')) {
                $mime = $file->getMimeType() ?: 'image/jpeg';
                $raw = file_get_contents($file->getRealPath());
                $imagePath = 'data:' . $mime . ';base64,' . base64_encode($raw ?: '');
            } else {
                $imagePath = $file->store('stores', 'public');
            }
        }

        $store = Store::create([
            'user_id' => $currentUser->id,
            'store_name' => $validated['store_name'],
            'owner_name' => $validated['owner_name'],
            'phone_number' => $validated['phone_number'],
            'address' => $validated['address'],
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'store_image_url' => $imagePath,
        ]);

        return response()->json([
            'message' => 'Toko baru berhasil didaftarkan.',
            'data' => [
                'id' => $store->id,
                'user_id' => $store->user_id,
                'sales_name' => $currentUser->name,
                'store_name' => $store->store_name,
                'owner_name' => $store->owner_name,
                'phone_number' => $store->phone_number,
                'address' => $store->address,
                'latitude' => (float) $store->latitude,
                'longitude' => (float) $store->longitude,
                'store_image_url' => $store->store_image_url ? url('storage/' . $store->store_image_url) : null,
                'is_my_store' => true,
            ],
        ], 201);
    }

    /**
     * Detail toko
     */
    public function show($id, Request $request)
    {
        $currentUser = $request->user();
        $store = Store::with('user:id,name,username')->findOrFail($id);
        $isMine = ((int) $store->user_id === (int) $currentUser->id);
        $canSeeFullContact = $isMine || $currentUser->isAdmin();

        return response()->json([
            'data' => [
                'id' => $store->id,
                'user_id' => (int) $store->user_id,
                'sales_name' => $store->user?->name,
                'store_name' => $store->store_name,
                'owner_name' => $store->owner_name,
                'phone_number' => $canSeeFullContact ? $store->phone_number : $this->maskPhoneNumber($store->phone_number),
                'address' => $store->address,
                'latitude' => (float) $store->latitude,
                'longitude' => (float) $store->longitude,
                'store_image_url' => $store->store_image_url
                    ? (str_starts_with($store->store_image_url, 'data:') || str_starts_with($store->store_image_url, 'http')
                        ? $store->store_image_url
                        : url('storage/' . $store->store_image_url))
                    : null,
                'is_my_store' => $isMine,
            ],
        ]);
    }

    private function maskPhoneNumber(?string $phone): string
    {
        $raw = trim((string) $phone);
        $len = strlen($raw);
        if ($len <= 4) {
            return str_repeat('*', max(0, $len));
        }
        $prefix = substr($raw, 0, min(4, max(2, $len - 4)));
        $suffix = substr($raw, -4);
        $middleLen = max(4, $len - strlen($prefix) - strlen($suffix));
        return $prefix . str_repeat('*', $middleLen) . $suffix;
    }
}
