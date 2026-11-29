FROM php:8.5-apache
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_HOME=/opt/composer
ENV PATH="/opt/composer/vendor/bin:${PATH}"

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev unzip \
    && docker-php-ext-install curl mbstring pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

RUN composer global require --no-interaction --prefer-dist \
    phpstan/phpstan:^2 \
    friendsofphp/php-cs-fixer:^3

COPY docker/php/app.ini /usr/local/etc/php/conf.d/app.ini
