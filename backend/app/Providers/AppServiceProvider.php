<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    private static bool $bootstrapChecked = false;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $appUrl = (string) config('app.url', '');
        if (str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
        }

        // Rate limiters untuk mencegah brute-force login & spam request API
        RateLimiter::for('login-web', function (Request $request) {
            $username = mb_strtolower(trim((string) $request->input('username', '')));
            return Limit::perMinute(5)
                ->by('web-login|' . $request->ip() . '|' . $username)
                ->response(function () {
                    return response()->view('admin.auth.login', [
                        'throttleError' => 'Terlalu banyak percobaan login. Silakan tunggu 1 menit sebelum mencoba lagi.',
                    ], 429);
                });
        });

        RateLimiter::for('login-api', function (Request $request) {
            $username = mb_strtolower(trim((string) $request->input('username', '')));
            return Limit::perMinute(5)
                ->by('api-login|' . $request->ip() . '|' . $username)
                ->response(function () {
                    return response()->json([
                        'message' => 'Terlalu banyak percobaan login. Silakan tunggu 1 menit sebelum mencoba lagi.',
                    ], 429);
                });
        });

        RateLimiter::for('api-general', function (Request $request) {
            return Limit::perMinute(60)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        View::composer('admin.layouts.app', function ($view) {
            $pendingReturnsCount = 0;
            try {
                $pendingReturnsCount = (int) DB::table('order_returns')
                    ->where('status', 'pending')
                    ->count();
            } catch (\Throwable) {
                $pendingReturnsCount = 0;
            }
            $view->with('navPendingReturnsCount', $pendingReturnsCount);
        });

        // Auto-migrate, seed, & cleanup satu kali per versi skema/data pada Vercel serverless
        if (!self::$bootstrapChecked && (getenv('VERCEL') || env('VERCEL'))) {
            self::$bootstrapChecked = true;
            $marker = '/tmp/.m21_db_bootstrapped_v10';
            if (!is_file($marker) && !empty(config('database.connections.pgsql.url'))) {
                try {
                    Artisan::call('migrate', ['--force' => true]);
                    $needsSeed = false;
                    try {
                        $needsSeed = DB::table('products')->count() === 0;
                    } catch (\Throwable) {
                        $needsSeed = true;
                    }
                    if ($needsSeed) {
                        Artisan::call('db:seed', ['--class' => 'TrialCatalogSeeder', '--force' => true]);
                    }
                    $needsStoreScheduleSeed = false;
                    try {
                        $needsStoreScheduleSeed = DB::table('stores')->whereNotNull('store_code')->count() < 1000;
                    } catch (\Throwable) {
                        $needsStoreScheduleSeed = false;
                    }
                    if ($needsStoreScheduleSeed) {
                        Artisan::call('db:seed', ['--class' => 'StoreScheduleSeeder', '--force' => true]);
                    }
                    // Hapus sales/toko lama non-Excel & seluruh transaksi penjualan/retur percobaan sebelumnya
                    $hasLegacySales = DB::table('users')
                        ->where('role', 'sales')
                        ->whereNotIn('username', \Database\Seeders\CleanupLegacyDataSeeder::KEEP_SALES_USERNAMES)
                        ->exists();
                    $hasLegacyStores = DB::table('stores')->whereNull('store_code')->exists();
                    if ($hasLegacySales || $hasLegacyStores) {
                        Artisan::call('db:seed', ['--class' => 'CleanupLegacyDataSeeder', '--force' => true]);
                    }
                    @file_put_contents($marker, date('c'));
                } catch (\Throwable $e) {
                    error_log('M21 Vercel DB bootstrap error: ' . $e->getMessage());
                }
            }
        }
    }
}
