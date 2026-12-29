FROM php:8.3-apache

RUN docker-php-ext-install -j"$(nproc)" pdo_mysql
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY . /var/www/app
WORKDIR /var/www/app

# Crea las tablas la primera vez y arranca. Con APP_DEMO=1, además, carga los datos inventados.
CMD ["sh", "-c", "php bin/instalar.php $([ \"$APP_DEMO\" = 1 ] && echo --demo) && exec apache2-foreground"]
