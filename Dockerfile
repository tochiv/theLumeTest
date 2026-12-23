FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# Пакеты для разработки оставлены намеренно: тесты запускаются в этом же образе.
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-scripts --ignore-platform-reqs

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions opcache pcntl pdo_pgsql redis
COPY docker/php/app.ini /usr/local/etc/php/conf.d/app.ini
ENV SERVER_NAME=:8000
WORKDIR /app
COPY --from=vendor /app /app
RUN php artisan package:discover \
    && chown -R www-data:www-data storage bootstrap/cache /config /data
USER www-data
EXPOSE 8000
