FROM php:8.3-apache

# Estensioni utili per PDO MySQL
RUN docker-php-ext-install pdo pdo_mysql

# Abilita mod_rewrite (utile per API future)
RUN a2enmod rewrite

# installa composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Permessi base
RUN chown -R www-data:www-data /var/www/html