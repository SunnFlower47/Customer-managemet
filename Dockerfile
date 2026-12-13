FROM php:8.3-fpm-bookworm

# Install system dependencies & PHP extensions required by Billing ISP (MikroTik + OLT SNMP + Excel/PDF + Backup + JWT)
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    unzip \
    zip \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libicu-dev \
    libsodium-dev \
    libsnmp-dev \
    snmp \
    default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mysqli \
        gd \
        zip \
        intl \
        bcmath \
        pcntl \
        opcache \
        exif \
        sodium \
        snmp \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copy custom PHP config
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-billing-isp.ini

WORKDIR /var/www/html

# Copy application source
COPY . /var/www/html

# Install PHP dependencies (production-safe, no dev tools needed at runtime; override in dev if desired)
RUN if [ -f composer.json ]; then \
        composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts; \
    fi

# Setup entrypoint & permissions
COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["php-fpm"]
