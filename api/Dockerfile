# The API, the queue worker and the scheduler all run from this one image.
FROM php:8.3-fpm-alpine

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql redis intl zip bcmath gd pcntl opcache

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
# git lets Composer fall back to cloning a package when GitHub limits
# anonymous downloads from this server's address.
RUN apk add --no-cache git unzip

RUN { \
      echo 'opcache.enable=1'; \
      echo 'opcache.validate_timestamps=0'; \
      echo 'opcache.memory_consumption=192'; \
      echo 'opcache.max_accelerated_files=20000'; \
      echo 'upload_max_filesize=8M'; \
      echo 'post_max_size=10M'; \
      echo 'memory_limit=256M'; \
      echo 'expose_php=Off'; \
    } > /usr/local/etc/php/conf.d/zz-sociel.ini

WORKDIR /var/www/api

# Dependencies first, so they are only reinstalled when they change.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev \
 && php artisan package:discover --ansi \
 && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker-entrypoint.sh /usr/local/bin/sociel-entrypoint
RUN chmod +x /usr/local/bin/sociel-entrypoint

ENTRYPOINT ["sociel-entrypoint"]
CMD ["php-fpm"]
