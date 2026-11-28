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
    libstdc++6 \
    --no-install-recommends

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mbstring bcmath zip

# Clear apt cache
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# Node.js 24 LTS (security fixes until April 2028), used only to build the
# CSS/JS with Vite. Copied from the official image built on the same Debian
# release as php:8.4-fpm (trixie), so the node binary's libraries match.
COPY --from=node:24-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-trixie-slim /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && node --version && npm --version

# Custom PHP configuration
COPY docker/php/custom.ini /usr/local/etc/php/conf.d/custom.ini

# Get latest Composer 2.x
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www