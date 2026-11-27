# syntax=docker/dockerfile:1.7
###############################################################################
# Códice IA — imagen multi-etapa
#   base        → PHP 8.4 + Apache + extensiones (mongodb, zip, gd, intl, opcache) + poppler
#   dev         → base + Composer (desarrollo local y CI)
#   vendor      → dependencias PHP de producción
#   assets      → build de Vite (Tailwind, módulos ES, Inter, Lucide)
#   production  → imagen final que despliega Render (target por defecto)
###############################################################################

ARG PHP_VERSION=8.4
ARG NODE_VERSION=22

# ----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-apache-trixie AS base

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    PORT=80 \
    COMPOSER_ALLOW_SUPERUSER=1

# apt por HTTPS: más seguro y evita proxies/firewalls que bloquean HTTP plano
RUN set -eux; \
    sed -i 's|http://deb.debian.org|https://deb.debian.org|g' /etc/apt/sources.list.d/debian.sources; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        poppler-utils \
        libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev libssl-dev \
        unzip git ca-certificates; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" zip gd intl opcache; \
    pecl install mongodb; \
    docker-php-ext-enable mongodb; \
    rm -rf /var/lib/apt/lists/* /tmp/pear

# Apache: DocumentRoot en /public, mod_rewrite y puerto configurable por $PORT (Render)
RUN set -eux; \
    a2enmod rewrite headers; \
    sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf; \
    sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf; \
    sed -ri 's!Listen 80!Listen ${PORT}!g' /etc/apache2/ports.conf; \
    sed -ri 's!<VirtualHost \*:80>!<VirtualHost *:${PORT}>!g' /etc/apache2/sites-available/000-default.conf; \
    echo 'ServerName localhost' > /etc/apache2/conf-available/servername.conf; \
    a2enconf servername

COPY docker/php/codice.ini /usr/local/etc/php/conf.d/zz-codice.ini
COPY docker/apache/security.conf /etc/apache2/conf-available/zz-security.conf
RUN a2enconf zz-security

WORKDIR /var/www/html

# ----------------------------------------------------------------------------
FROM base AS dev
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
# pcov: cobertura de código para `composer test:coverage` (solo en desarrollo/CI)
RUN set -eux; \
    cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"; \
    pecl install pcov; \
    docker-php-ext-enable pcov; \
    echo 'pcov.enabled=0' > "$PHP_INI_DIR/conf.d/zz-pcov.ini"; \
    rm -rf /tmp/pear

# ----------------------------------------------------------------------------
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# ----------------------------------------------------------------------------
FROM node:${NODE_VERSION}-trixie-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ----------------------------------------------------------------------------
FROM base AS production

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/opcache-prod.ini /usr/local/etc/php/conf.d/zz-opcache-prod.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN set -eux; \
    composer dump-autoload --no-dev --classmap-authoritative --no-interaction; \
    rm -f /usr/bin/composer; \
    rm -rf legacy tests docs node_modules; \
    mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; \
    chown -R www-data:www-data storage bootstrap/cache; \
    chmod +x docker/entrypoint.sh

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT}/up" || exit 1

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["apache2-foreground"]
