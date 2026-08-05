#!/bin/sh

set -eu

load_secret() {
    variable="$1"
    file_variable="${variable}_FILE"
    eval "file_path=\${$file_variable:-}"
    if [ -n "$file_path" ]; then
        if [ ! -r "$file_path" ]; then
            echo "Required secret file for $variable is unavailable." >&2
            exit 78
        fi
        value="$(cat "$file_path")"
        export "$variable=$value"
        unset "$file_variable"
    fi
}

load_secret APP_KEY
load_secret DB_PASSWORD

mkdir -p \
    storage/app/private/backups \
    storage/app/private/audit-exports \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

exec "$@"
