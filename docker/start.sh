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

# Run idempotent demo seeder ONLY when explicitly allowed in production or in non-production environments (RBA-40).
SHOULD_SEED="0"
if [ "$RUN_SEED" != "false" ]; then
    if [ "$APP_ENV" != "production" ] || [ "$ALLOW_DEMO_SEED" = "true" ]; then
        SHOULD_SEED="1"
    fi
fi

if [ "$SHOULD_SEED" = "1" ]; then
    STATUS_LINE=$(php -r "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); \$users = App\Models\User::count(); \$pemilik = App\Models\User::where('email', 'pemilik@rba.com')->exists() ? 1 : 0; \$programs = App\Models\Program::count(); \$classes = App\Models\StudyClass::count(); \$sessions = App\Models\ClassSession::count(); \$tutors = App\Models\Tutor::count(); \$needs = (\$pemilik === 0 || \$programs === 0 || \$classes === 0 || \$sessions === 0 || \$tutors === 0) ? 1 : 0; echo \"NEEDS_SEED={\$needs}|INFO  DB check: users={\$users} pemilik={\$pemilik} programs={\$programs} classes={\$classes} sessions={\$sessions} tutors={\$tutors}\";")
    NEEDS_SEED=$(echo "$STATUS_LINE" | cut -d'|' -f1 | cut -d'=' -f2)
    echo "$STATUS_LINE" | cut -d'|' -f2-

    if [ "$NEEDS_SEED" = "1" ]; then
        echo "INFO  Seeding missing master data and demo accounts..."
        php artisan db:seed --force
        php -r "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo 'INFO  After seed: users=' . App\Models\User::count() . ' pemilik=' . (App\Models\User::where('email', 'pemilik@rba.com')->exists() ? 1 : 0) . ' programs=' . App\Models\Program::count() . ' classes=' . App\Models\StudyClass::count() . ' sessions=' . App\Models\ClassSession::count() . ' tutors=' . App\Models\Tutor::count() . PHP_EOL;"
    fi
else
    echo "INFO  Skipping automatic demo seeding (production mode without ALLOW_DEMO_SEED=true)."
fi

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}"
