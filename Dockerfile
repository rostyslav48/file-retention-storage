# ---- PHP runtime shared by all PHP stages ------------------------------------
FROM php:8.3-fpm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql sockets bcmath pcntl opcache intl zip

COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

# ---- Tooling image: Composer on top of the runtime (used by bin/check) -------
FROM base AS dev

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && mkdir -p /composer-cache && chmod 777 /composer-cache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_CACHE_DIR=/composer-cache

# ---- Production dependencies -------------------------------------------------
FROM dev AS vendor

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize

# ---- Front-end assets --------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# ---- Application (php-fpm, queue worker, scheduler) --------------------------
FROM base AS app

COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build
COPY docker/php/entrypoint.sh /usr/local/bin/app-entrypoint

# www-data has no writable home; tinker needs one for its config.
ENV XDG_CONFIG_HOME=/tmp
USER www-data

ENTRYPOINT ["sh", "/usr/local/bin/app-entrypoint"]
CMD ["php-fpm"]

# ---- Web server --------------------------------------------------------------
FROM nginx:1.27-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
COPY --from=assets /app/public/build /var/www/html/public/build
