FROM php:8.3-fpm-bookworm AS app
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip libicu-dev libxml2-dev \
    && docker-php-ext-install intl pdo_mysql dom simplexml xml xmlwriter \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts
COPY . .
RUN php bin/console importmap:install && php bin/console asset-map:compile \
    && mkdir -p var && chown -R www-data:www-data var

FROM nginx:alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=app /app/public /app/public
