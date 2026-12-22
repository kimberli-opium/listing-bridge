FROM php:8.4-apache AS base
RUN docker-php-ext-install mysqli \
    && apt-get update \
    && apt-get install --yes --no-install-recommends cron unzip \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/crontab /etc/cron.d/listing-bridge
RUN chmod 0644 /etc/cron.d/listing-bridge
WORKDIR /app
COPY composer.json composer.lock ./

# Tests and code checks
FROM base AS dev
RUN composer install --no-interaction --no-progress
COPY . .

# The web page and the cron job
FROM base AS app
RUN composer install --no-interaction --no-progress --no-dev --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative
