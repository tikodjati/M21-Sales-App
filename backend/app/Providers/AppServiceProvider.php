<?php

namespace App\Providers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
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

        // Auto-migrate & seed 147 produk secara idempoten sekali saat cold start di Vercel
        if (!self::$bootstrapChecked && (getenv('VERCEL') || env('VERCEL'))) {
            self::$bootstrapChecked = true;
            $marker = '/tmp/.m21_db_bootstrapped_v2';
            if (!is_file($marker) && !empty(config('database.connections.pgsql.url'))) {
                try {
                    if (!Schema::hasTable('products') || !Schema::hasTable('users')) {
                        Artisan::call('migrate', ['--force' => true]);
                    } else {
                        Artisan::call('migrate', ['--force' => true]);
                    }
                    Artisan::call('db:seed', ['--class' => 'TrialCatalogSeeder', '--force' => true]);
                    @file_put_contents($marker, date('c'));
                } catch (\Throwable $e) {
                    error_log('M21 Vercel DB bootstrap error: ' . $e->getMessage());
                }
            }
        }
    }
}
