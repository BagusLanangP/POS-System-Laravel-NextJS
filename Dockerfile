# Image backend Laravel untuk Railway. Frontend (folder frontend/) di-deploy terpisah ke Vercel.
FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pdo_pgsql bcmath intl opcache zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dependensi dulu supaya layer ini di-cache selama composer.lock tidak berubah.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN mkdir -p bootstrap/cache storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && composer dump-autoload --no-dev --optimize

# Railway mengisi PORT. Cache dibuat saat start karena env baru tersedia di runtime.
CMD ["sh", "-c", "php artisan config:cache && php artisan route:cache && exec frankenphp php-server --root public --listen :${PORT:-8080}"]
