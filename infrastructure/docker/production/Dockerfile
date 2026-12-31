# INNOVPOINTAGE — image de production unique (Dokploy ou tout hôte Docker).
# Un seul conteneur sert l'interface React (Nginx) et l'API Laravel (PHP-FPM) ;
# la même image sert aussi la file de tâches et le planificateur (commande différente).

# 1. Interface React construite.
FROM node:24-alpine AS frontend
WORKDIR /build/frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund --loglevel=error
COPY frontend/ ./
RUN npm run build

# 2. Dépendances PHP (sans outils de développement).
FROM composer:2 AS vendor
WORKDIR /build/backend
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY backend/ ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

# 3. Exécution : PHP 8.4-FPM + Nginx + Supervisor (Alpine, image légère).
FROM php:8.4-fpm-alpine
RUN apk add --no-cache nginx supervisor bash postgresql-client libpq libzip icu-libs libpng libjpeg-turbo freetype \
    && apk add --no-cache --virtual .build $PHPIZE_DEPS libpq-dev libzip-dev icu-dev libpng-dev libjpeg-turbo-dev freetype-dev linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql zip intl gd bcmath pcntl opcache \
    && apk del .build && rm -rf /etc/nginx/http.d/default.conf

COPY infrastructure/docker/production/php.ini /usr/local/etc/php/conf.d/zz-innovpointage.ini
COPY infrastructure/docker/production/fpm.conf /usr/local/etc/php-fpm.d/zz-innovpointage.conf
COPY infrastructure/docker/production/nginx.conf /etc/nginx/http.d/innovpointage.conf
COPY infrastructure/docker/production/supervisord.conf /etc/supervisord.conf
COPY --chmod=755 infrastructure/docker/production/entrypoint.sh /usr/local/bin/innov-entrypoint

WORKDIR /var/www/backend
COPY --from=vendor --chown=www-data:www-data /build/backend /var/www/backend
COPY --from=frontend /build/frontend/dist /var/www/frontend
RUN mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s CMD php -r 'exit(@file_get_contents("http://127.0.0.1/up") === false ? 1 : 0);'
ENTRYPOINT ["innov-entrypoint"]
CMD ["web"]
