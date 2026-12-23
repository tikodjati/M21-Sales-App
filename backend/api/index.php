<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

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

// 2. Pastikan Symfony/Laravel tidak memotong prefix "/api" akibat SCRIPT_NAME=/api/index.php
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

// 3. Siapkan direktori /tmp yang writable di lingkungan serverless Vercel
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

$setEnvDefault = static function (string $key, string $value) use ($setEnv): void {
    $current = getenv($key);
    if ($current === false || $current === '') {
        $current = $_ENV[$key] ?? $_SERVER[$key] ?? '';
    }
    if (!is_string($current) || trim($current) === '') {
        $setEnv($key, $value);
    }
};

// Default konfigurasi serverless Vercel (dipindah dari vercel.json agar tidak menimpa Environment Variables Dashboard)
$setEnv('VERCEL', '1');
$setEnv('VIEW_COMPILED_PATH', '/tmp/storage/framework/views');
$setEnv('APP_SERVICES_CACHE', '/tmp/bootstrap/cache/services.php');
$setEnv('APP_PACKAGES_CACHE', '/tmp/bootstrap/cache/packages.php');
$setEnv('APP_CONFIG_CACHE', '/tmp/bootstrap/cache/config.php');
$setEnv('APP_ROUTES_CACHE', '/tmp/bootstrap/cache/routes.php');
$setEnv('APP_EVENTS_CACHE', '/tmp/bootstrap/cache/events.php');

$setEnvDefault('APP_NAME', 'M21 Sales System');
$setEnvDefault('APP_ENV', 'production');
$setEnvDefault('APP_DEBUG', 'false');
$setEnvDefault('LOG_CHANNEL', 'stderr');
$setEnvDefault('LOG_LEVEL', 'warning');
$setEnvDefault('DB_CONNECTION', 'pgsql');
$setEnvDefault('SESSION_DRIVER', 'cookie');
$setEnvDefault('SESSION_LIFETIME', '120');
$setEnvDefault('SESSION_SECURE_COOKIE', 'true');
$setEnvDefault('CACHE_STORE', 'array');
$setEnvDefault('QUEUE_CONNECTION', 'sync');

// 4. Normalisasi Neon DATABASE_URL / DB_URL / POSTGRES_URL (case-insensitive & toleran format psql '...')
$allEnv = array_merge(getenv() ?: [], $_ENV, $_SERVER);
$rawDbUrl = '';
$preferredKeys = ['db_url', 'database_url', 'postgres_url', 'postgres_url_non_pooling', 'database_url_unpooled', 'postgres_prisma_url'];
foreach ($preferredKeys as $want) {
    foreach ($allEnv as $k => $v) {
        if (!is_string($k) || !is_string($v)) {
            continue;
        }
        $normKey = strtolower(trim($k));
        if ($normKey === $want && trim($v) !== '') {
            $rawDbUrl = trim($v);
            break 2;
        }
    }
}
// Fallback jika hanya ada PGHOST/PGUSER/PGPASSWORD/PGDATABASE
if ($rawDbUrl === '' && !empty($allEnv['PGHOST']) && !empty($allEnv['PGDATABASE'])) {
    $pgUser = rawurlencode((string) ($allEnv['PGUSER'] ?? 'postgres'));
    $pgPass = rawurlencode((string) ($allEnv['PGPASSWORD'] ?? ''));
    $pgHost = trim((string) $allEnv['PGHOST']);
    $pgDb = trim((string) $allEnv['PGDATABASE']);
    $rawDbUrl = "postgresql://{$pgUser}:{$pgPass}@{$pgHost}/{$pgDb}?sslmode=require";
}
if ($rawDbUrl !== '') {
    // Jika ter-paste dalam format: psql 'postgresql://...'
    if (preg_match('/(postgres(?:ql)?:\/\/[^\s\'"]+)/i', $rawDbUrl, $m)) {
        $rawDbUrl = $m[1];
    }
    $cleanDbUrl = preg_replace('/([?&])channel_binding=[^&]*&?/', '$1', $rawDbUrl);
    $cleanDbUrl = rtrim((string) $cleanDbUrl, '?&');
    $setEnv('DB_URL', $cleanDbUrl);
    $setEnv('DATABASE_URL', $cleanDbUrl);
    $setEnv('DB_CONNECTION', 'pgsql');
}

// 5. Pastikan APP_KEY valid base64 (otomatis & deterministik antar instance serverless)
$existingKey = getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? '');
if (!is_string($existingKey) || $existingKey === '' || !str_starts_with($existingKey, 'base64:')) {
    $seed = ($existingKey ?: '') . '|' . ($rawDbUrl ?: 'm21-sales-trial-default-key');
    $setEnv('APP_KEY', 'base64:' . base64_encode(hash('sha256', $seed, true)));
}

// 6. Pastikan APP_URL otomatis menggunakan HTTPS domain Vercel aktif
$existingUrl = getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? '');
if (!is_string($existingUrl) || $existingUrl === '' || str_contains($existingUrl, 'localhost')) {
    $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? getenv('VERCEL_URL') ?: '';
    if ($host !== '') {
        $setEnv('APP_URL', 'https://' . preg_replace('#^https?://#', '', (string) $host));
    }
}

// 7. Boot Laravel 13 dan tangani request HTTP secara penuh
require __DIR__ . '/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__ . '/../bootstrap/app.php';

$app->handleRequest(Request::capture());
