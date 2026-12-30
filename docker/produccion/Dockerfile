# Imagen de producción de Documenta (DOC-39): PHP 8.3 con Apache, para ARM64.
#   docker build --platform linux/arm64 -f docker/produccion/Dockerfile --build-arg VERSION=v2.N .
# Sirve para el sitio (sin orden), el programador (`php artisan schedule:work`) y las tareas sueltas.
# No migra ni siembra: eso es un paso del despliegue.
# REGISTRO: si Docker Hub limita las descargas, --build-arg REGISTRO=public.ecr.aws/docker/library
ARG REGISTRO=docker.io/library
FROM ${REGISTRO}/composer:2 AS composer_bin

# PHP, Apache y las extensiones, sin compiladores ni paquetes -dev en lo que queda.
# libc6-dev se nombra aparte: la imagen de PHP lo pide como «libc-dev», un nombre genérico que purge no reconoce.
FROM ${REGISTRO}/php:8.3-apache-bookworm AS base
RUN set -eux; \
    apt-get update; \
    apt-get upgrade -y; \
    savedAptMark="$(apt-mark showmanual)"; \
    apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libpq-dev; \
    docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype; \
    docker-php-ext-install -j"$(nproc)" intl zip gd pdo_mysql pdo_pgsql opcache; \
    apt-mark auto '.*' > /dev/null; \
    apt-mark manual $savedAptMark > /dev/null; \
    ldd "$(php -r 'echo ini_get("extension_dir");')"/*.so \
        | awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) { next }; gsub("^/(usr/)?", "", so); printf "*%s\n", so }' \
        | sort -u | xargs -r dpkg-query --search | cut -d: -f1 | sort -u | xargs -r apt-mark manual > /dev/null; \
    apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false $PHPIZE_DEPS libc6-dev; \
    rm -rf /var/lib/apt/lists/*; \
    if command -v gcc; then echo "Quedó el compilador en la imagen." >&2; exit 1; fi; \
    if dpkg -s linux-libc-dev > /dev/null 2>&1; then echo "Quedaron los encabezados del kernel en la imagen." >&2; exit 1; fi; \
    php -r 'foreach (["intl", "xmlreader", "zip", "gd", "pdo_mysql", "pdo_pgsql", "Zend OPcache"] as $e) { if (! extension_loaded($e)) { fwrite(STDERR, "Falta la extensión $e\n"); exit(1); } }'

FROM base AS vendor
COPY --from=composer_bin /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

FROM ${REGISTRO}/node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
# Todo el contexto, para que Tailwind rastree lo mismo que «npm run build» en el árbol (menos lo que
# .dockerignore deja fuera). Con .gitignore se salta vendor/ y node_modules/, como en el VPS.
COPY . .
# Filament y las vistas se leen desde vendor al compilar el CSS (ver CLAUDE.md).
COPY --from=vendor /var/www/html/vendor ./vendor
RUN npm run build

FROM vendor AS app
ARG VERSION=
COPY . .
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && ln -s ../storage/app/public public/storage \
    && composer install --no-dev --optimize-autoloader --no-interaction \
    && if [ -n "$VERSION" ]; then echo "$VERSION" > VERSION; fi
COPY --from=assets /app/public/build ./public/build

FROM base
COPY --from=app /var/www/html /var/www/html
COPY docker/produccion/php.ini /usr/local/etc/php/conf.d/zz-documenta.ini
COPY docker/produccion/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/produccion/entrypoint.sh /usr/local/bin/entrypoint.sh
# Sin registro de acceso: las direcciones llevan códigos de enlaces y búsquedas con cédulas.
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && echo 'Listen 8080' > /etc/apache2/ports.conf \
    && a2enmod rewrite \
    && a2disconf other-vhosts-access-log \
    && ! grep -RhE '^[[:space:]]*(CustomLog|TransferLog)' /etc/apache2/apache2.conf /etc/apache2/conf-enabled /etc/apache2/mods-enabled /etc/apache2/sites-enabled \
    && apache2ctl configtest
EXPOSE 8080
# Con SIGWINCH (el de la imagen de Apache) se termina lo que se está atendiendo antes de salir. A las
# órdenes de artisan (programador y tareas sueltas) entrypoint.sh se la pasa como SIGTERM.
STOPSIGNAL SIGWINCH
ENTRYPOINT ["entrypoint.sh"]
CMD ["apache2-foreground"]
