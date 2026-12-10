# The demo in one container for a server or a VM (see "Running the demo with Docker" in README.md): FrankenPHP,
# PHP in the web server Caddy, serves it, with HTTPS from Let's Encrypt for the domain in SERVER_NAME; SQLite keeps
# the data inside the container, and docker/entrypoint.sh loads the demo data at every start and again every
# DEMO_RESET_INTERVAL seconds.

FROM composer/composer:2-bin@sha256:2990de2e55e336422625cdac47b76dcf66a19e5b624d9c8b2f2c30a016242a58 AS composer

FROM dunglas/frankenphp:1.14.1-php8.4-trixie@sha256:0cc79768c49b8e9a7696cdc7acce50357bb9f8b97bf75bdeedebf9b740b2a39a

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    DEMO_RESET_INTERVAL=7200

# the extensions composer.lock asks for that the PHP image does not have, plus the opcode cache
RUN install-php-extensions gd intl opcache zip \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --from=composer /composer /usr/bin/composer

# the dependencies first, so that a change of the code alone reuses this layer
COPY composer.json composer.lock symfony.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress

COPY . ./
# dump-env writes the .env files of prod into .env.local.php, which the variables of the container still override;
# the scripts clear and warm the cache of the prod environment and copy the assets of the bundles into public/
RUN COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --classmap-authoritative \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-env prod \
    && COMPOSER_ALLOW_SUPERUSER=1 composer run-script --no-dev post-install-cmd \
    && useradd --no-create-home demo \
    && chown -R demo:demo var /config/caddy /data/caddy

# the image's FrankenPHP may bind the ports 80 and 443 without root
USER demo

ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
