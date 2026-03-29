FROM php:8.2-apache

# Composer (for PHPMailer)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Install system deps and PHP extensions used by the project
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libzip-dev \
        unzip \
        default-mysql-client \
        msmtp-mta \
        ca-certificates \
    && docker-php-ext-install pdo_mysql mysqli \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Custom php.ini
COPY docker/php.ini /usr/local/etc/php/conf.d/custom.ini

# Configure msmtp (used by PHP mail()) to relay to MailHog in docker-compose
COPY docker/msmtprc /etc/msmtprc
RUN chmod 0644 /etc/msmtprc

WORKDIR /var/www/html

# Copy application files into the image so the container can run without a host bind-mount
COPY . /var/www/html

# Ensure proper permissions for Apache user (for mounted volumes this is a soft step)
RUN chown -R www-data:www-data /var/www/html || true

# Configure Apache: set custom DirectoryIndex to serve news.html as default
# and allow .htaccess overrides in /var/www/html in case the app needs them.
RUN sed -i "s/DirectoryIndex .*/DirectoryIndex news.html index.php index.html/" /etc/apache2/mods-enabled/dir.conf \
    && sed -i "s/AllowOverride None/AllowOverride All/" /etc/apache2/apache2.conf || true

EXPOSE 80

CMD ["apache2-foreground"]
