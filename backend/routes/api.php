<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderReturnController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SalesTimelineController;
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
    try {
        \Illuminate\Support\Facades\DB::selectOne('SELECT 1');
        return response()->json(['ok' => true]);
    } catch (\Throwable) {
        return response()->json(['ok' => false], 500);
    }
});
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login-api');

// Authenticated Routes (Bearer Token via Laravel Sanctum + rate limit 60 req/menit)
Route::middleware(['auth:sanctum', 'throttle:api-general'])->group(function () {
    // Auth & Profile
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Stores & Territory
    Route::get('/stores', [StoreController::class, 'index']);
    Route::post('/stores', [StoreController::class, 'store']);
    Route::get('/stores/{id}', [StoreController::class, 'show']);
    Route::get('/stores/{id}/product-history', [StoreController::class, 'productHistory']);
    Route::get('/stores/{id}/recommendations', [StoreController::class, 'recommendations']);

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

    // Returns (Retur Kiriman & Retur Tagihan)
    Route::get('/returns', [OrderReturnController::class, 'index']);
    Route::post('/returns', [OrderReturnController::class, 'store']);

    // SFA Linimasa & Perekam Perjalanan Sales
    Route::get('/timeline', [SalesTimelineController::class, 'index']);
    Route::post('/timeline/shift/start', [SalesTimelineController::class, 'startShift']);
    Route::post('/timeline/shift/end', [SalesTimelineController::class, 'endShift']);
    Route::post('/timeline/ping', [SalesTimelineController::class, 'ping']);
});
