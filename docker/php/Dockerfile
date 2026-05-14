FROM php:8.2-fpm-alpine

# Runtime dependencies
RUN apk add --no-cache \
    icu-dev \
    oniguruma-dev \
    libzip-dev \
    unzip \
    git

# PHP extensions required by the project
RUN docker-php-ext-install \
    bcmath \
    pdo_mysql \
    opcache \
    intl \
    zip

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# OPcache tuned for development (revalidates on every request)
RUN { \
    echo 'opcache.enable=1'; \
    echo 'opcache.revalidate_freq=0'; \
    echo 'opcache.validate_timestamps=1'; \
    echo 'opcache.max_accelerated_files=20000'; \
    echo 'opcache.memory_consumption=256'; \
} > /usr/local/etc/php/conf.d/opcache.ini

WORKDIR /var/www/html

# Init script — runs before php-fpm (or any other CMD)
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Healthcheck: port 9000 opens only after entrypoint finishes and php-fpm starts.
# messenger_worker uses this to know migrations are done before consuming.
HEALTHCHECK --interval=5s --timeout=3s --start-period=120s --retries=20 \
    CMD php -r "fsockopen('localhost', 9000) or exit(1);"

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
