#!/bin/sh
set -eu
cd /var/www/html
until [ -s storage/app_key ]; do sleep 2; done
APP_KEY=$(cat storage/app_key)
cat > .env <<EOF
APP_NAME="AI SEO Manager"
APP_ENV=local
APP_KEY=${APP_KEY}
APP_DEBUG=true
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
REDIS_SHARED_DB=2
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=file
WORKER_HMAC_SECRET=${WORKER_HMAC_SECRET}
EOF
php artisan package:discover --ansi
php artisan horizon &
php artisan worker:drain-results --sleep=1 &
php artisan ai:dispatch --sleep=1 &
wait
