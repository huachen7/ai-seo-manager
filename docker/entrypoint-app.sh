#!/bin/sh
set -eu
cd /var/www/html
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache storage/app
if [ ! -s storage/app_key ]; then
  php artisan key:generate --show > storage/app_key
fi
APP_KEY=$(cat storage/app_key)
cat > .env <<EOF
APP_NAME="AI SEO Manager"
APP_ENV=local
APP_KEY=${APP_KEY}
APP_DEBUG=true
APP_URL=${APP_URL:-http://localhost:8080}
DB_CONNECTION=mysql
DB_HOST=${DB_HOST:-mysql}
DB_PORT=3306
DB_DATABASE=${DB_DATABASE:-aiseo}
DB_USERNAME=${DB_USERNAME:-aiseo}
DB_PASSWORD=${DB_PASSWORD:-preview_secret}
REDIS_CLIENT=phpredis
REDIS_HOST=${REDIS_HOST:-redis}
REDIS_PASSWORD=
REDIS_PORT=6379
REDIS_DB=0
REDIS_SHARED_DB=2
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=file
WORKER_HMAC_SECRET=${WORKER_HMAC_SECRET}
GOOGLE_CLIENT_ID=${GOOGLE_CLIENT_ID:-}
GOOGLE_CLIENT_SECRET=${GOOGLE_CLIENT_SECRET:-}
GOOGLE_REDIRECT_URI=${GOOGLE_REDIRECT_URI:-http://localhost:8080/integrations/google/callback}
FIXTURE_HOST=${FIXTURE_HOST:-demo-fixture.aiseo.internal}
EOF
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1);}'; do
  sleep 2
done
php artisan package:discover --ansi
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link || true
chown -R www-data:www-data storage bootstrap/cache .env
php-fpm -D
exec nginx -g 'daemon off;'
