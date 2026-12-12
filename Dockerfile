# syntax=docker/dockerfile:1

# Dois alvos:
#   dev         usado pelo compose.yaml (./dev.sh, .\dev.ps1): inclui as dependências de
#               desenvolvimento, porque o seed de demonstração usa as factories (Faker).
#   production  estágio final (alvo padrão de `docker build .`): `composer install --no-dev`,
#               sem Pest, Faker, Larastan nem Pint na imagem.

FROM composer:2 AS composer

FROM php:8.3-cli-alpine AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql gd intl pcntl zip opcache

COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

EXPOSE 8000

ENTRYPOINT ["entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

FROM base AS dev

# Dependências primeiro: a camada só é refeita quando o composer.json muda.
COPY composer.json composer.lock* ./
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache public

USER www-data

FROM base AS production

COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && rm -f bootstrap/cache/packages.php bootstrap/cache/services.php \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache public

USER www-data
