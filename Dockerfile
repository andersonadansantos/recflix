FROM php:8.2-apache

# Habilita rewrite do Apache (necessario para .htaccess)
RUN a2enmod rewrite headers \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Instala extensoes PHP necessarias
RUN apt-get update && apt-get install -y --no-install-recommends \
        libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
        libicu-dev libxml2-dev libssl-dev libcurl4-openssl-dev libonig-dev \
        unzip default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql mysqli mbstring curl zip intl \
    && docker-php-ext-enable gd pdo_mysql mysqli mbstring curl zip intl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Copia a aplicacao
COPY . /var/www/html/

# Permissoes de escrita para storage
RUN mkdir -p /var/www/html/storage/logs /var/www/html/storage/locks /var/www/html/storage/cache \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 775 /var/www/html/storage

EXPOSE 80
CMD ["apache2-foreground"]
