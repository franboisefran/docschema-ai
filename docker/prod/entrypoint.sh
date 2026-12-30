#!/bin/sh
set -eu

mkdir -p \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/public \
    /var/www/html/storage/app/extractions \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

if [ "${SKIP_OPTIMIZE:-false}" != "true" ]; then
    runuser -u www-data -- php artisan optimize
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    runuser -u www-data -- php artisan migrate --force
fi

if [ "${1:-}" = "php-fpm" ]; then
    exec "$@"
fi

exec runuser -u www-data -- "$@"