<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

define('LARAVEL_START', microtime(true));

// 1. Layani aset statis Web Admin (/css, /js, /fonts, /favicon.ico) langsung dengan header cache
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (preg_match('#^/(css|js|fonts)/#', $requestPath) || $requestPath === '/favicon.ico') {
    $publicDir = realpath(__DIR__ . '/../public');
    $candidate = $publicDir ? realpath($publicDir . $requestPath) : false;
    if ($publicDir && $candidate && str_starts_with($candidate, $publicDir) && is_file($candidate)) {
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        $mimeTypes = [
            'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
            'ttf' => 'font/ttf',
            'woff2' => 'font/woff2',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'ico' => 'image/x-icon',
        ];
        header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
        header('Cache-Control: public, max-age=86400');
        readfile($candidate);
        exit;
    }
}

// 2. Siapkan direktori /tmp yang writable di lingkungan serverless Vercel
$tmpDirs = [
    '/tmp/storage/framework/views',
    '/tmp/storage/framework/cache/data',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/logs',
    '/tmp/storage/app/public/proofs',
    '/tmp/bootstrap/cache',
];
foreach ($tmpDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

$setEnv = static function (string $key, string $value): void {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
};

$setEnv('VERCEL', '1');
$setEnv('VIEW_COMPILED_PATH', '/tmp/storage/framework/views');
$setEnv('APP_SERVICES_CACHE', '/tmp/bootstrap/cache/services.php');
$setEnv('APP_PACKAGES_CACHE', '/tmp/bootstrap/cache/packages.php');
$setEnv('APP_CONFIG_CACHE', '/tmp/bootstrap/cache/config.php');
$setEnv('APP_ROUTES_CACHE', '/tmp/bootstrap/cache/routes.php');
$setEnv('APP_EVENTS_CACHE', '/tmp/bootstrap/cache/events.php');

// 3. Normalisasi Neon DATABASE_URL / DB_URL (hapus channel_binding bila libpq belum mendukung)
$rawDbUrl = getenv('DB_URL') ?: getenv('DATABASE_URL') ?: ($_ENV['DB_URL'] ?? $_ENV['DATABASE_URL'] ?? '');
if (is_string($rawDbUrl) && $rawDbUrl !== '') {
    $cleanDbUrl = preg_replace('/([?&])channel_binding=[^&]*&?/', '$1', $rawDbUrl);
    $cleanDbUrl = rtrim((string) $cleanDbUrl, '?&');
    $setEnv('DB_URL', $cleanDbUrl);
    $setEnv('DATABASE_URL', $cleanDbUrl);
    $setEnv('DB_CONNECTION', 'pgsql');
}

// 4. Pastikan APP_KEY valid base64 (otomatis & deterministik antar instance serverless)
$existingKey = getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? '');
if (!is_string($existingKey) || $existingKey === '' || !str_starts_with($existingKey, 'base64:')) {
    $seed = ($existingKey ?: '') . '|' . ($rawDbUrl ?: 'm21-sales-trial-default-key');
    $setEnv('APP_KEY', 'base64:' . base64_encode(hash('sha256', $seed, true)));
}

// 5. Pastikan APP_URL otomatis menggunakan HTTPS domain Vercel aktif
$existingUrl = getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '');
if (!is_string($existingUrl) || $existingUrl === '' || str_contains($existingUrl, 'localhost')) {
    $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? getenv('VERCEL_URL') ?: '';
    if ($host !== '') {
        $setEnv('APP_URL', 'https://' . ltrim((string) $host, 'https://'));
    }
}

// 6. Boot Laravel 13
require __DIR__ . '/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__ . '/../bootstrap/app.php';

// 7. Auto-migrate & seed 147 produk + akun trial secara idempoten sekali saat cold start pertama
$bootstrapMarker = '/tmp/.m21_db_bootstrapped';
if ($rawDbUrl !== '' && !is_file($bootstrapMarker)) {
    try {
        $app->make(ConsoleKernel::class)->bootstrap();
        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => 'TrialCatalogSeeder', '--force' => true]);
        @file_put_contents($bootstrapMarker, date('c'));
    } catch (\Throwable $e) {
        error_log('M21 auto-bootstrap warning: ' . $e->getMessage());
    }
}

$app->handleRequest(Request::capture());
