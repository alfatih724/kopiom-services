FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM dunglas/frankenphp:1-php8.4-alpine
RUN install-php-extensions pdo_pgsql opcache pcntl bcmath \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /app
COPY --from=vendor /app /app
COPY docker/entrypoint.sh /usr/local/bin/kopiom
RUN chmod +x /usr/local/bin/kopiom \
    && php artisan package:discover --ansi \
    && adduser -D -u 1000 kopiom \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
    && chown -R kopiom:kopiom storage bootstrap/cache /data/caddy /config/caddy
USER kopiom
ENV SERVER_NAME=:8000 LOG_CHANNEL=stderr
EXPOSE 8000
ENTRYPOINT ["kopiom"]
CMD ["web"]
