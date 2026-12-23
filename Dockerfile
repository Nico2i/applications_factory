FROM composer:2 AS composer
FROM node:22-trixie-slim AS node

FROM php:8.4-apache-trixie

RUN apt-get update \
    && apt-get install --yes --no-install-recommends git unzip openssh-client rsync libicu-dev libpq-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" intl pcntl pdo_mysql pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/fabrique.ini
COPY docker/entrypoint.sh /usr/local/bin/fabrique-entrypoint

WORKDIR /app
COPY composer.json composer.lock symfony.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY . .
RUN APP_ENV=prod COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-interaction \
    && chmod +x /usr/local/bin/fabrique-entrypoint \
    && rm -rf var && mkdir var && chown www-data:www-data var

# Après l'installation : Composer, lancé en root, ne doit rien écrire dans ce dossier personnel.
ENV APP_ENV=prod \
    HOME=/app/var/home \
    SSH_KEY_PATH=/app/var/ssh/id_ed25519 \
    GIT_SSH_COMMAND="ssh -i /app/var/ssh/id_ed25519 -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o UserKnownHostsFile=/app/var/ssh/known_hosts"

VOLUME /app/var
ENTRYPOINT ["fabrique-entrypoint"]
CMD ["apache2-foreground"]
