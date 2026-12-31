FROM node:22-alpine AS web
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.ts tsconfig.json ./
COPY resources resources
COPY public public
ARG VITE_REVERB_APP_KEY VITE_REVERB_HOST VITE_REVERB_PORT VITE_REVERB_SCHEME
RUN npm run build

FROM php:8.3-fpm-bookworm AS app
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions && install-php-extensions redis pdo_mysql intl gd zip pcntl bcmath opcache && apt-get update && apt-get install -y --no-install-recommends mariadb-client openssl && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --prefer-dist --no-interaction --no-autoloader
COPY . .
COPY --from=web /app/public/build public/build
RUN composer dump-autoload --no-dev --optimize && chown -R www-data:www-data storage bootstrap/cache
COPY docker/php/php.ini /usr/local/etc/php/conf.d/hrms.ini
USER www-data

FROM nginx:1.27-alpine AS nginx
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /app/public /app/public
