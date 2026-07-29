# syntax=docker/dockerfile:1

FROM composer:2 AS vendor
WORKDIR /app
COPY database/ database/
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader --ignore-platform-reqs

FROM node:22-alpine AS assets
WORKDIR /app
# Vite inlines VITE_*-prefixed env vars into the compiled JS at build time, not
# runtime — Coolify env vars set on the running container never reach this
# stage, so the browser-facing Reverb connection details must be passed in
# here explicitly. See docker-compose.yml's build.args and README's Coolify
# deployment section.
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT
ARG VITE_REVERB_SCHEME
ENV VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY \
    VITE_REVERB_HOST=$VITE_REVERB_HOST \
    VITE_REVERB_PORT=$VITE_REVERB_PORT \
    VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME
COPY package.json package-lock.json* ./
RUN npm ci
COPY resources/ resources/
COPY vite.config.* ./
COPY --from=vendor /app/vendor/ vendor/
RUN npm run build

FROM php:8.3-fpm AS app

RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx supervisor libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev \
        libzip-dev libonig-dev libxml2-dev libicu-dev unzip git \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring exif pcntl posix bcmath gd zip intl opcache sockets \
    && pecl install redis && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor/ vendor/
COPY --from=assets /app/public/build/ public/build/

COPY docker/nginx/app.conf /etc/nginx/sites-enabled/default
COPY docker/supervisor/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-app.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN mkdir -p /var/www/html/storage/framework/{cache,sessions,views} \
             /var/www/html/storage/logs \
             /var/www/html/bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
