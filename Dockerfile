# Image PHP + Apache avec l'extension mysqli
FROM php:8.3-apache

RUN docker-php-ext-install mysqli

# L'utilisateur d'Apache (www-data) prend le numéro 1000, celui du premier utilisateur Linux :
# il peut ainsi écrire dans le dossier images/cartes partagé avec la machine (voir docker-compose.yml)
RUN usermod -u 1000 www-data && groupmod -g 1000 www-data

# Copie du site dans le dossier servi par Apache
COPY . /var/www/html/

# Apache doit pouvoir écrire les images envoyées depuis l'administration
RUN chown -R www-data:www-data /var/www/html/images
