#!/bin/sh
set -e

# Writable folders of the bundle (tests kernel) and of the demo app
for dir in /var/www/core/var /var/www/core/demo/var; do
    mkdir -p "$dir"
    chown -R www-data:www-data "$dir"
done

if [ -n "$DB_HOST" ]; then
    tries=0
    until pg_isready -q -h "$DB_HOST" -p "${DB_PORT:-5432}"; do
        tries=$((tries + 1))
        if [ "$tries" -gt 30 ]; then
            echo "Database not reachable after 30 attempts, starting anyway" >&2
            break
        fi
        sleep 1
    done
fi

exec "$@"
