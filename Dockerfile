# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# base: PHP-FPM 8.6 + extensiile necesare aplicației
# ---------------------------------------------------------------------------
ARG PHP_VERSION=8.6
FROM php:${PHP_VERSION}-fpm-alpine AS base

# install-php-extensions instalează automat bibliotecile de sistem necesare
# și sare peste extensiile deja prezente (pdo_sqlite vine cu imaginea oficială).
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
# mbstring nu mai vine implicit în imaginea oficială PHP 8.6, așa că îl cerem explicit.
RUN install-php-extensions mbstring pdo_pgsql pdo_mysql intl gd zip bcmath opcache pcntl \
    && for ext in ctype dom fileinfo filter hash mbstring openssl pcre pdo_sqlite session tokenizer xml; do \
        php -m | grep -qix "$ext" || { echo "Lipsește extensia PHP: $ext" >&2; exit 1; }; \
    done

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# vendor: dependențele Composer de producție
# ---------------------------------------------------------------------------
FROM base AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist

# ---------------------------------------------------------------------------
# assets: Vite build într-un stage separat (Node nu ajunge în imaginea finală)
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /var/www/html/vendor ./vendor
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---------------------------------------------------------------------------
# app: imaginea de producție (php-fpm, fără Node)
# ---------------------------------------------------------------------------
FROM base AS app
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
COPY docker/run-as-www.php /usr/local/bin/run-as-www.php

RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-interaction \
    && rm -f .env bootstrap/cache/*.php \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /usr/local/bin/app-entrypoint

# Fără USER: entrypoint-ul repară permisiunile volumelor ca root, apoi rulează aplicația ca www-data.
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

HEALTHCHECK --interval=10s --timeout=5s --start-period=60s --retries=6 \
    CMD test -f /tmp/app-ready && php -r 'exit(@fsockopen("127.0.0.1", 9000) ? 0 : 1);' || exit 1

# ---------------------------------------------------------------------------
# web: Nginx care servește fișierele statice și trimite PHP spre app:9000
# ---------------------------------------------------------------------------
FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public

# ---------------------------------------------------------------------------
# test: dependențe de dezvoltare, pentru `make test` (Pest, Pint, Larastan)
# ---------------------------------------------------------------------------
FROM base AS test
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --no-interaction \
    && rm -f .env bootstrap/cache/*.php \
    && cp .env.example .env \
    && php artisan key:generate --ansi
CMD ["composer", "test"]
