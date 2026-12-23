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

        // Auto-migrate & seed hanya jika database benar-benar masih kosong (hemat latensi cold start)
        if (!self::$bootstrapChecked && (getenv('VERCEL') || env('VERCEL'))) {
            self::$bootstrapChecked = true;
            $marker = '/tmp/.m21_db_bootstrapped_v4';
            if (!is_file($marker) && !empty(config('database.connections.pgsql.url'))) {
                try {
                    $needsBootstrap = false;
                    try {
                        $needsBootstrap = DB::table('products')->count() === 0;
                    } catch (\Throwable) {
                        $needsBootstrap = true;
                    }
                    if ($needsBootstrap) {
                        Artisan::call('migrate', ['--force' => true]);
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
