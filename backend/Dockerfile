# syntax=docker/dockerfile:1

# PHP 8.5 with nginx in front of php-fpm.
#
# The built-in PHP server would be one line instead of this, and would be
# single-threaded: the frontend renders on the server, so a page request makes
# an API request while the first one is still open, and a single-threaded server
# deadlocks on exactly that. Worth the extra config to not hand a reviewer a
# hanging page.
FROM php:8.5-fpm-alpine AS base

RUN apk add --no-cache nginx supervisor

# opcache ships compiled into this image; it only needs switching on.
RUN docker-php-ext-enable opcache || true

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dependencies first, so editing source does not invalidate the install layer.
COPY composer.json composer.lock symfony.lock ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-interaction \
        --prefer-dist \
        --no-progress

COPY . .

RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p var/cache var/log \
    && chown -R www-data:www-data var

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    APP_DATA_DIR=/app/data

RUN php bin/console cache:warmup --env=prod \
    && chown -R www-data:www-data var

COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisord.conf

EXPOSE 8000

HEALTHCHECK --interval=10s --timeout=3s --start-period=15s --retries=5 \
    CMD wget -qO- "http://127.0.0.1:8000/api/payroll?month=2026-07" >/dev/null || exit 1

CMD ["supervisord", "-c", "/etc/supervisord.conf"]
