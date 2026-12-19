#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"

# Derive deterministic valid Laravel base64 APP_KEY if platform injected a plain secret
if [ -n "${APP_KEY:-}" ] && [[ "${APP_KEY}" != base64:* ]]; then
  export APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
fi

# Automatically adopt Render's external HTTPS URL when APP_URL is unset
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
  export APP_URL="${RENDER_EXTERNAL_URL}"
fi

# Configure Apache listening port dynamically for Render / Railway / Cloud Run
sed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure writable Laravel directories & storage symlink
mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs storage/app/public/proofs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
php artisan storage:link --force >/dev/null 2>&1 || true

# Run migrations and idempotent 147-product trial catalog seeder
php artisan migrate --force
php artisan db:seed --class=TrialCatalogSeeder --force

# Optimize config, routes, and Blade views for fast responses
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground
