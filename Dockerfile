# Lychee-PHP: Laravel on PHP 8.4 + Apache + SQLite, with its packages installed the way a developer would.

# 1. Front-end packages from npm (Lychee, Mango, Bootstrap) copied into public/vendor.
FROM node:22-alpine AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
RUN npm run build

# 2. PHP packages from Composer (Laravel, php-iiif from GitHub, PHPUnit). Laravel's scripts run
#    in the last stage, once the application is there.
FROM composer:2 AS php-packages
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts

# 3. The site. The official PHP image already has pdo_sqlite and the extensions Laravel needs.
FROM php:8.4-apache
# mod_headers: CORS on stored files (docker/apache.conf).
RUN a2enmod headers
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/html
COPY --from=php-packages /app/vendor ./vendor
COPY --from=frontend /app/public/vendor ./public/vendor
COPY . .
RUN php artisan package:discover
# Run through sh, so the script needn't be executable (editing it from Windows can drop the bit).
ENTRYPOINT ["sh", "docker/entrypoint.sh"]
