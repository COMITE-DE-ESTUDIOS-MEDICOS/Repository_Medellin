# Imagen de ENSAYO (PostgreSQL 18). No es la de producción.
FROM php:8.3-cli-bookworm AS vendor
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libpq-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" intl zip gd pdo_pgsql && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
# Filament y las vistas se leen desde vendor al compilar el CSS (ver CLAUDE.md).
COPY --from=vendor /app/vendor ./vendor
COPY app ./app
RUN npm run build

FROM vendor AS app
RUN apt-get update && apt-get install -y --no-install-recommends postgresql-client && rm -rf /var/lib/apt/lists/*
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
RUN composer install --no-dev --optimize-autoloader --no-interaction
COPY --from=assets /app/public/build ./public/build
COPY docker/ensayo/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && echo "upload_max_filesize=64M\npost_max_size=64M\nmax_file_uploads=50\nmemory_limit=512M" > /usr/local/etc/php/conf.d/ensayo.ini
EXPOSE 8000
ENTRYPOINT ["entrypoint.sh"]
