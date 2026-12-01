FROM node:20-alpine AS assets
WORKDIR /assets
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY templates ./templates
COPY src ./src
COPY tailwind.config.js ./
RUN mkdir -p public/assets && npm run build

FROM php:8.3-apache

RUN apt-get update && apt-get install -y \
    libpq-dev \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libwebp-dev \
    libfreetype6-dev \
    libicu-dev \
    libonig-dev \
    unzip \
    git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_pgsql pgsql intl gd zip mbstring opcache \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction
COPY . .
COPY --from=assets /assets/public/assets /var/www/html/public/assets
RUN mkdir -p storage/logs storage/cache storage/twig storage/rate-limits public/uploads \
    && chown -R www-data:www-data storage public/uploads

EXPOSE 80
CMD ["sh", "-c", "vendor/bin/phinx migrate -e production && if [ \"$SEED_DEMO\" = \"1\" ]; then php bin/seed-demo.php; fi && apache2-foreground"]
