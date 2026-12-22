# Development image: PHP-FPM served by the nginx container. No Node.js: assets go through AssetMapper.
# OPcache is built into PHP since 8.5: no extension to install.
ARG PHP_VERSION=8.5

FROM php:${PHP_VERSION}-fpm

ARG USER_ID=1000
ARG GROUP_ID=1000

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        libicu-dev \
        libpq-dev \
        libzip-dev \
        postgresql-client \
        unzip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql zip \
    && pecl install apcu xdebug pcov \
    && docker-php-ext-enable apcu xdebug pcov

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# www-data gets the host UID/GID so files created in the bind mount belong to the host user
RUN usermod --non-unique --uid "${USER_ID}" www-data \
    && groupmod --non-unique --gid "${GROUP_ID}" www-data \
    && mkdir -p /var/www/core /var/www/.composer \
    && chown -R www-data:www-data /var/www

WORKDIR /var/www/core

COPY docker/app/entrypoint.sh /entrypoint
RUN chmod +x /entrypoint

EXPOSE 9000
ENTRYPOINT ["/entrypoint"]
CMD ["php-fpm"]
