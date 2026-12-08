# syntax=docker/dockerfile:1.10
# Image applicative : PHP 8.5 FPM (Laravel 13). Versions épinglées, voir docs/versions.md.

ARG PHP_VERSION=8.5
ARG NODE_VERSION=26
ARG COMPOSER_VERSION=2.9

FROM composer:${COMPOSER_VERSION} AS composer

# --- Dépendances PHP (sans dev) ---------------------------------------------
# OPcache est intégré et toujours compilé depuis PHP 8.5 : pas de docker-php-ext-install.
FROM php:${PHP_VERSION}-fpm-alpine AS php-base
RUN apk add --no-cache icu-libs libzip fcgi \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" bcmath intl pcntl pdo_mysql zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/pear
COPY infra/docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY infra/docker/php/www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY infra/docker/php/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod 0755 /usr/local/bin/app-entrypoint
WORKDIR /var/www/html
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

# --- Développement : code monté depuis l'hôte ---------------------------------
FROM php-base AS dev
COPY --from=composer /usr/bin/composer /usr/bin/composer
USER www-data

# --- Dépendances PHP de production ------------------------------------------------
FROM php-base AS vendor
COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# --- Assets front : Wayfinder génère les types via artisan, d'où PHP + Node ---
FROM node:${NODE_VERSION}-alpine AS node

FROM vendor AS assets
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN apk add --no-cache libstdc++ libatomic \
    && ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN composer dump-autoload --no-dev \
    && cp .env.example .env \
    && php artisan key:generate --no-interaction \
    && php artisan package:discover \
    && npm run build

# --- Image de production ------------------------------------------------------------
FROM php-base AS prod
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /var/www/html/public/build ./public/build
COPY --from=composer /usr/bin/composer /usr/bin/composer
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && rm /usr/bin/composer \
    && rm -rf tests infra/secrets .env .env.* node_modules
USER www-data
HEALTHCHECK --interval=30s --timeout=5s --retries=3 \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 || exit 1
