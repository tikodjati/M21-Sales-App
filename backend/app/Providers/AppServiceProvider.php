<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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

        // Auto-migrate & seed jika database kosong atau belum memiliki kolom sku/principle/category
        if (!self::$bootstrapChecked && (getenv('VERCEL') || env('VERCEL'))) {
            self::$bootstrapChecked = true;
            $marker = '/tmp/.m21_db_bootstrapped_v5';
            if (!is_file($marker) && !empty(config('database.connections.pgsql.url'))) {
                try {
                    $needsBootstrap = false;
                    $needsSeed = false;
                    try {
                        $needsSeed = DB::table('products')->count() === 0;
                        // Pastikan kolom metadata terstruktur sudah ada; jika belum, jalankan migrate
                        DB::table('products')->select('sku')->limit(1)->first();
                    } catch (\Throwable) {
                        $needsBootstrap = true;
                    }
                    if ($needsBootstrap || $needsSeed) {
                        Artisan::call('migrate', ['--force' => true]);
                    }
                    if ($needsSeed) {
                        Artisan::call('db:seed', ['--class' => 'TrialCatalogSeeder', '--force' => true]);
                    }
                    @file_put_contents($marker, date('c'));
                } catch (\Throwable $e) {
                    error_log('M21 Vercel DB bootstrap error: ' . $e->getMessage());
                }
            }
        }
    }
}
