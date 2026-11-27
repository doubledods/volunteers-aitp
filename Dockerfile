FROM php:8.4-fpm

# Match www-data UID/GID to the host user
# so PHP-FPM workers can read/write mounted volumes
ARG UID
ARG GID
RUN usermod -u $UID www-data && groupmod -g $GID www-data

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libzip-dev \
    libonig-dev \
    zip \
    unzip \
    --no-install-recommends

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mbstring bcmath zip

# Clear apt cache
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# Node.js 16 (webpack 5.1 needs it), copied from the official image
# because NodeSource's setup_16.x may not install on the newer Debian base
COPY --from=node:16-bullseye-slim /usr/local/ /usr/local/

# Custom PHP configuration
COPY docker/php/custom.ini /usr/local/etc/php/conf.d/custom.ini

# Get latest Composer 2.x
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www