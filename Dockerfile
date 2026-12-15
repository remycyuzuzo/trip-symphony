FROM composer:2 AS composer

FROM php:8.5-cli-trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libonig-dev libpng-dev libwebp-dev unzip \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd mbstring pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
RUN install -d -o www-data -g www-data /app/vendor /app/var/cache
USER www-data
