<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\OrderReturnController as AdminOrderReturnController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\StoreController as AdminStoreController;
use App\Http\Controllers\Admin\TimelineController as AdminTimelineController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('admin.dashboard');
});

Route::prefix('admin')->name('admin.')->group(function () {
    // Login Admin (dilindungi rate limiter 5 percobaan/menit)
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:login-web')->name('login.submit');

    // Area Terlindungi Khusus Admin
    Route::middleware('admin.web')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        // 1. Ringkasan Dashboard
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // 2. Master Produk / Barang
        Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
        Route::get('/products/suggest', [AdminProductController::class, 'suggest'])->name('products.suggest');
        Route::get('/products/create', [AdminProductController::class, 'create'])->name('products.create');
        Route::post('/products', [AdminProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [AdminProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [AdminProductController::class, 'update'])->name('products.update');
        Route::post('/products/{product}/toggle-active', [AdminProductController::class, 'toggleActive'])->name('products.toggle');

        // 3. Pesanan, Diskon & Verifikasi Pembayaran
        Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status');
        Route::post('/orders/{order}/items/{item}/discount', [AdminOrderController::class, 'applyDiscount'])->name('orders.discount');
        Route::post('/orders/{order}/payments/record', [AdminOrderController::class, 'recordPayment'])->name('orders.record-payment');
        Route::post('/orders/{order}/settlements/{settlement}/verify', [AdminOrderController::class, 'verifySettlement'])->name('orders.verify-settlement');
        Route::post('/orders/{order}/settlements/{settlement}/reject', [AdminOrderController::class, 'rejectSettlement'])->name('orders.reject-settlement');

        // 3b. Persetujuan Retur Kiriman & Tagihan (diajukan oleh Sales via mobile)
        Route::get('/returns', [AdminOrderReturnController::class, 'index'])->name('returns.index');
        Route::get('/returns/{orderReturn}', [AdminOrderReturnController::class, 'show'])->name('returns.show');
        Route::post('/returns/{orderReturn}/approve', [AdminOrderReturnController::class, 'approve'])->name('returns.approve');
        Route::post('/returns/{orderReturn}/reject', [AdminOrderReturnController::class, 'reject'])->name('returns.reject');

        // 3c. SFA Linimasa & Perekam Perjalanan Sales
        Route::get('/timeline', [AdminTimelineController::class, 'index'])->name('timeline.index');

        // 4. Data Toko, Teritori & Riwayat Pembelian Produk
        Route::get('/stores', [AdminStoreController::class, 'index'])->name('stores.index');
        Route::get('/stores/{store}', [AdminStoreController::class, 'show'])->name('stores.show');
        Route::get('/stores/{store}/edit', [AdminStoreController::class, 'edit'])->name('stores.edit');
        Route::put('/stores/{store}', [AdminStoreController::class, 'update'])->name('stores.update');

        // 5. Kelola Akun Sales & Admin
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
    });
});
