<?php

namespace App\Providers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
