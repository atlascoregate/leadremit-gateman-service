FROM php:8.2-apache

COPY /apache/default.conf /etc/apache2/sites-enabled/000-default.conf

# Force apt to use HTTPS to bypass port 80 blocking
RUN echo "deb https://deb.debian.org/debian trixie main" > /etc/apt/sources.list && \
    echo "deb https://deb.debian.org/debian trixie-updates main" >> /etc/apt/sources.list && \
    echo "deb https://deb.debian.org/debian-security trixie-security main" >> /etc/apt/sources.list

RUN apt-get update && apt-get install -y \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zlib1g-dev \
    libzip-dev \
    nano \
    gcc \
    git \
    make \
    autoconf \
    libprotobuf-dev \
    protobuf-compiler \
    zip \
    unzip \
    ca-certificates \
    gnupg \
    && rm -rf /var/lib/apt/lists/*

# Install Node.js 18 (moved AFTER apt-get so ca-certificates is available)
RUN curl -fsSL https://deb.nodesource.com/setup_18.x | bash - && \
    apt-get install -y nodejs && \
    rm -rf /var/lib/apt/lists/*

# PHP extensions
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip
RUN docker-php-ext-enable pdo_mysql

RUN a2enmod rewrite

RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# Install Composer
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

WORKDIR /var/www/html

COPY / ./

RUN chown -R www-data:www-data /var/www && \
    chmod 755 /var/www && \
    chown -R www-data:www-data storage bootstrap/cache && \
    chmod -R 775 storage bootstrap/cache

RUN composer install --no-dev --no-interaction --optimize-autoloader

RUN npm install && npm run build