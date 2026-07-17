FROM php:8.5-fpm

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    APP_RUNTIME_OPTIONS='{"disable_dotenv":true}'

RUN apt-get update && apt-get install -y \
    --no-install-recommends \
    unzip \
    supervisor \
    libicu-dev \
    libonig-dev \
    libpq-dev \
    librabbitmq-dev \
    libssl-dev \
    pkg-config \
    gcc \
    g++ \
    make \
    autoconf \
    && docker-php-ext-install intl mbstring opcache pdo_pgsql \
    && pecl channel-update pecl.php.net \
    && pecl install amqp redis apcu opentelemetry \
    && docker-php-ext-enable amqp redis apcu opentelemetry \
    && apt-get purge -y --auto-remove \
        gcc \
        g++ \
        make \
        autoconf \
        pkg-config \
    && rm -rf /var/lib/apt/lists/* /tmp/pear ~/.pearrc

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock symfony.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-progress \
    --no-scripts \
    --no-autoloader

COPY bin ./bin
COPY config ./config
COPY migrations ./migrations
COPY public ./public
COPY src ./src
COPY templates ./templates
COPY deploy/supervisor/supervisord.conf /etc/supervisor/supervisord.conf
COPY deploy/supervisor/outbox-relay.conf /etc/supervisor/conf.d/outbox-relay.conf

RUN composer dump-autoload \
    --no-dev \
    --optimize \
    && mkdir -p var/cache var/log /var/log/supervisor /var/run/supervisor \
    && chown -R www-data:www-data var /var/log/supervisor /var/run/supervisor /usr/local/var/run

USER www-data

EXPOSE 9000

CMD ["php-fpm"]
