#!/bin/sh
set -e

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache

if [ ! -e public/storage ]; then
    php artisan storage:link || true
fi

php artisan config:clear
php artisan route:cache
php artisan view:cache

php artisan migrate --force

# Seed once when RUN_SEED=true and the users table is empty.
if [ "$RUN_SEED" = "true" ]; then
    USER_COUNT=$(php -r "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Models\User::count();")
    echo "INFO  RUN_SEED=true, current users count: ${USER_COUNT}"
    if [ "${USER_COUNT}" = "0" ]; then
        php artisan db:seed --force
    fi
fi

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}"
