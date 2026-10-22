# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# base: PHP 8.4-FPM с расширениями и Composer, общая для dev и prod
# ---------------------------------------------------------------------------
FROM php:8.4-fpm AS base

RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libjpeg-dev \
    libwebp-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    gcc \
    make \
    autoconf \
    pkg-config \
    && rm -rf /var/lib/apt/lists/*

# gd с JPEG и WebP: PhotoService пережимает загруженные фото в JPEG и читает WebP
RUN docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd

# Лимиты загрузки фото (до 7 файлов по 8 МБ)
COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini

# Redis на PHP 8.4: обновляем канал и ставим расширение
RUN pecl channel-update pecl.php.net \
    && pecl install redis \
    && docker-php-ext-enable redis

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# dev: + pdo_sqlite (phpunit.xml гоняет тесты на sqlite :memory:) и dev-зависимости
# ---------------------------------------------------------------------------
FROM base AS dev

RUN apt-get update && apt-get install -y libsqlite3-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_sqlite

# Секреты (.env, yandex_key.json) исключены в .dockerignore и подключаются volume'ом
COPY . .
RUN composer install --optimize-autoloader --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# prod: только прод-зависимости, OPcache включён, без sqlite и dev-пакетов
# ---------------------------------------------------------------------------
FROM base AS prod

RUN docker-php-ext-enable opcache \
    && { \
        echo 'opcache.enable=1'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'opcache.max_accelerated_files=10000'; \
        echo 'opcache.validate_timestamps=0'; \
    } > /usr/local/etc/php/conf.d/opcache-prod.ini

COPY . .
RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# nginx: статика из public/. В прод-схеме кода на хосте нет, поэтому
# nginx берёт файлы из собственного образа, а PHP отдаёт контейнеру php.
# ---------------------------------------------------------------------------
FROM nginx:alpine AS nginx

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
