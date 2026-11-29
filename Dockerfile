FROM php:8.4.28-apache-bookworm

ARG DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
        default-mysql-client \
        git \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libsqlite3-dev \
        libzip-dev \
        unzip \
        zip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        curl \
        gd \
        gettext \
        intl \
        mbstring \
        mysqli \
        pdo_mysql \
        pdo_sqlite \
        zip \
    && pecl install redis xdebug \
    && docker-php-ext-enable redis xdebug \
    && a2enmod rewrite headers \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# PHP settings (previously .docker/config/php/php.ini)
RUN printf 'memory_limit = 256M\npost_max_size = 100M\nupload_max_filesize = 100M\nerror_reporting = E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED\n' \
    > /usr/local/etc/php/conf.d/zz-app.ini

# Apache vhost (previously .docker/config/vhosts/000-default.conf)
RUN printf '%s\n' \
    '<VirtualHost *:80>' \
    '    ServerName localhost' \
    '    DocumentRoot /var/www/html/public' \
    '    DirectoryIndex index.php' \
    '    <Directory /var/www/html/public>' \
    '        Options Indexes FollowSymLinks' \
    '        AllowOverride All' \
    '        Require all granted' \
    '    </Directory>' \
    '    ErrorLog ${APACHE_LOG_DIR}/error.log' \
    '    CustomLog ${APACHE_LOG_DIR}/access.log combined' \
    '</VirtualHost>' \
    > /etc/apache2/sites-available/000-default.conf

# Application code and dependencies live in the image, so a fresh `up --build`
# works without running Composer on the host.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
COPY bin/ bin/
COPY config/ config/
COPY migrations/ migrations/
COPY public/ public/
COPY src/ src/
RUN composer install --no-scripts --prefer-dist --optimize-autoloader --no-interaction \
    && mkdir -p var/cache var/log \
    && chown -R www-data:www-data var

# Symfony 5.1 Dotenv requires the file to exist; real values come from Compose.
RUN printf 'APP_ENV=prod\n' > /var/www/html/.env
