FROM php:8.4-apache-bookworm AS base
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends ca-certificates curl libpq-dev libzip-dev libicu-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libfreetype-dev unzip; \
    curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc -o /usr/share/keyrings/pgdg.asc; \
    echo 'deb [signed-by=/usr/share/keyrings/pgdg.asc] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main' > /etc/apt/sources.list.d/pgdg.list; \
    apt-get update; apt-get install -y --no-install-recommends postgresql-client-18; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    docker-php-ext-install -j2 gd pdo_pgsql pgsql zip bcmath intl exif opcache; \
    a2enmod rewrite headers; \
    cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    printf 'memory_limit=192M\nupload_max_filesize=12M\npost_max_size=16M\nmax_execution_time=120\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/autonexo.ini"; \
    rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html

FROM base AS servidor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN mkdir -p bootstrap/cache storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-scripts \
    && composer check-platform-reqs --no-dev

FROM node:22-bookworm-slim AS cliente
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=servidor /var/www/html/vendor/ ./vendor/
COPY . .
RUN npm run build

FROM base
# Feriados móviles para el plazo del IMT en las transferencias.
RUN docker-php-ext-install calendar \
    && php -r 'exit(easter_days(2026) === 15 ? 0 : 1);'
COPY --from=servidor /var/www/html/ ./
COPY --from=cliente /app/public/build/ ./public/build/
COPY deploy/render/apache.conf /etc/apache2/sites-available/000-default.conf
RUN chown -R www-data:www-data storage bootstrap/cache \
    && printf 'StartServers 1\nMinSpareServers 1\nMaxSpareServers 2\nMaxRequestWorkers 3\nMaxConnectionsPerChild 200\n' > /etc/apache2/mods-available/mpm_prefork.conf
ENV PORT=10000
EXPOSE 10000
CMD ["sh", "deploy/render/arranque.sh"]
