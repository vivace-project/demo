#!/bin/sh
# Loads the demo data before FrankenPHP starts and again every DEMO_RESET_INTERVAL seconds (0 turns that off), so
# that every visitor finds the demo as the README describes it, with its dates around today, and what visitors
# changed goes away. Without APP_SECRET, the container makes a random one: its sessions end with it anyway.
set -eu

if [ -z "${APP_SECRET:-}" ]; then
    APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')
    export APP_SECRET
fi

php bin/console app:demo:reset --no-interaction

if [ "${DEMO_RESET_INTERVAL:-0}" -gt 0 ]; then
    while sleep "$DEMO_RESET_INTERVAL"; do
        php bin/console app:demo:reset --no-interaction || echo 'The reset of the demo data failed.' >&2
    done &
fi

# the entrypoint of the FrankenPHP image, which starts "frankenphp run" with the arguments of CMD
exec docker-php-entrypoint "$@"
