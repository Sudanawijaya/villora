FROM node:24-bookworm-slim AS assets
WORKDIR /build
COPY package*.json ./
RUN npm ci
COPY resources resources
COPY vite.config.ts tsconfig.json ./
RUN npm run build

FROM python:3.12-slim AS concierge
WORKDIR /service
COPY ai/requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY ai/main.py ai/check_gemini.py .
USER 65534
CMD ["python","-m","uvicorn","main:app","--host","0.0.0.0","--port","8015"]

FROM php:8.4-apache AS web
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql && a2enmod rewrite \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && printf 'upload_max_filesize=8M\npost_max_size=16M\ndisplay_errors=Off\n' > /usr/local/etc/php/conf.d/tour.ini \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --no-autoloader
COPY . .
COPY --from=assets /build/public/build public/build
RUN mkdir -p bootstrap/cache storage/app/private storage/logs \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views \
    && composer dump-autoload --no-dev --optimize --no-scripts \
    && php artisan package:discover && chown -R www-data:www-data storage bootstrap/cache
