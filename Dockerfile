FROM php:8.2-apache

# Enable Apache mod_rewrite & mod_headers for Authorization header & CORS
RUN a2enmod rewrite headers

# Install mysqli extension for MySQL / TiDB Cloud
RUN docker-php-ext-install mysqli pdo pdo_mysql

# Allow .htaccess overrides inside /var/www/html
RUN printf '<Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/gamerental.conf \
    && a2enconf gamerental

# Copy project files
COPY . /var/www/html/

# Ensure uploads folder is writable
RUN mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html/uploads

EXPOSE 80
