FROM php:8.2-apache

RUN docker-php-ext-install pdo_mysql

COPY . /var/www/html/
RUN rm -rf /var/www/html/.git /var/www/html/Dockerfile

CMD sh -c "sed -i 's/Listen 80/Listen ${PORT:-8080}/g' /etc/apache2/ports.conf && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT:-8080}>/g' /etc/apache2/sites-available/000-default.conf && apache2-foreground"