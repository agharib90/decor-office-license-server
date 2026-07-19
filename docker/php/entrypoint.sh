#!/bin/sh

set -eu

mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data \
    storage \
    bootstrap/cache 2>/dev/null || true

if [ "${1:-}" = "php" ] && [ "${2:-}" = "artisan" ]; then
    exec gosu www-data "$@"
fi

exec "$@"