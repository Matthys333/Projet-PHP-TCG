# Image PHP + Apache avec l'extension mysqli
FROM php:8.3-apache

RUN docker-php-ext-install mysqli

# Copie du site dans le dossier servi par Apache
COPY . /var/www/html/

# Apache doit pouvoir écrire les images envoyées depuis l'administration
RUN chown -R www-data:www-data /var/www/html/images
