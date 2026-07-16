FROM php:8.4-cli AS php-base

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1

RUN set -eux; \
    apt-get update; \
    apt-get install -y \
    --no-install-recommends \
    libicu-dev \
    libonig-dev \
    libpq-dev \
    librabbitmq-dev \
    libssl-dev \
    pkg-config \
    gcc \
    g++ \
    make \
    autoconf; \
    docker-php-ext-install intl mbstring opcache pcntl pdo_pgsql; \
    pecl channel-update pecl.php.net; \
    pecl install amqp redis apcu opentelemetry; \
    docker-php-ext-enable amqp redis apcu opentelemetry; \
    apt-get purge -y --auto-remove \
        gcc \
        g++ \
        make \
        autoconf \
        pkg-config; \
    rm -rf /var/lib/apt/lists/* /tmp/pear ~/.pearrc

WORKDIR /app

ENV APP_RUNTIME_OPTIONS='{"disable_dotenv":true}'

FROM php-base AS build

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends unzip; \
    rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-progress \
    --no-scripts \
    --no-autoloader

COPY . .

RUN composer dump-autoload \
    --no-dev \
    --optimize \
    --classmap-authoritative

FROM php-base AS app

COPY --from=build /app /app

RUN mkdir -p /app/var/cache /app/var/log \
    && chown -R www-data:www-data /app/var

USER www-data

CMD ["php", "-d", "apc.enable_cli=1", "-d", "opcache.enable_cli=1", "bin/console", "messenger:consume", "async", "--no-debug"]
