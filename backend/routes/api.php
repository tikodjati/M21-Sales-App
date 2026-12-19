<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\VisitController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| M21 Sales App REST API Routes
|--------------------------------------------------------------------------
*/

// Public Routes
Route::get('/health', function () {
    $driver = (string) config('database.default');
    $hasUrl = !empty(config("database.connections.{$driver}.url"));
    $envKeys = array_values(array_filter(
        array_unique(array_merge(array_keys(getenv() ?: []), array_keys($_ENV), array_keys($_SERVER))),
        fn ($k) => is_string($k) && preg_match('/(DB|DATABASE|POSTGRES|NEON|PG)/i', $k)
    ));
    try {
        $users = \App\Models\User::count();
        $products = \App\Models\Product::count();
        return response()->json([
            'ok' => true,
            'db_driver' => $driver,
            'has_db_url' => $hasUrl,
            'users' => $users,
            'products' => $products,
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'ok' => false,
            'db_driver' => $driver,
            'has_db_url' => $hasUrl,
            'db_env_keys' => $envKeys,
            'error_type' => class_basename($e),
            'error' => preg_replace('/postgres(ql)?:\/\/[^\s]+/i', '[redacted-url]', $e->getMessage()),
        ], 500);
    }
});
Route::post('/login', [AuthController::class, 'login']);

// Authenticated Routes (Bearer Token via Laravel Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    // Auth & Profile
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Stores & Territory
    Route::get('/stores', [StoreController::class, 'index']);
    Route::post('/stores', [StoreController::class, 'store']);
    Route::get('/stores/{id}', [StoreController::class, 'show']);

    // Visits & Geofence Check-in
    Route::post('/visits/check-in', [VisitController::class, 'checkIn']);
    Route::post('/visits/{id}/cancel', [VisitController::class, 'cancel']);

    // Products Catalog
    Route::get('/products', [ProductController::class, 'index']);

    // Orders & Taking Order
    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel']);
    Route::post('/orders/{id}/mark-paid', [OrderController::class, 'markAsPaid']);
});
