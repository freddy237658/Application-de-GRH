# Image PHP de développement pour INNOVPOINTAGE (Laravel 13).
FROM php:8.4-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libzip-dev libicu-dev libpng-dev libjpeg-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql zip intl gd bcmath pcntl \
    && pecl install redis && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Utilisateur non root aligné sur l'utilisateur WSL (UID 1000 par défaut).
ARG UID=1000
ARG GID=1000
RUN groupadd -g "${GID}" dev && useradd -m -u "${UID}" -g "${GID}" dev
USER dev

WORKDIR /var/www/backend
