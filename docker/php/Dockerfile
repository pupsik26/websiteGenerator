FROM php:8.4-fpm

# 1. Системные зависимости + инструменты для компиляции расширений
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    gcc \
    make \
    autoconf \
    pkg-config \
    && rm -rf /var/lib/apt/lists/*

# 2. Стандартные расширения PHP
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd

# 3. ИСПРАВЛЕНИЕ для Redis на PHP 8.4: обновляем канал и ставим расширение
RUN pecl channel-update pecl.php.net \
    && pecl install redis \
    && docker-php-ext-enable redis

# 4. Устанавливаем Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# 5. Рабочая директория
WORKDIR /var/www/html

# 6. Копируем проект (секреты .env и yandex_key.json исключены в .dockerignore
#    и подключаются при запуске через volume)
COPY . .

# 7. Устанавливаем зависимости
# (теперь версии PHP совпадают, поэтому --ignore-platform-reqs больше не нужен и даже вреден)
RUN composer install --no-dev --optimize-autoloader --no-interaction

# 8. Выдаем правильные права на папки для записи
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 9000
CMD ["php-fpm"]
