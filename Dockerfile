FROM php:7.4-fpm AS base

# Установлены зависимости для pdo_mysql вместо sqlite3
RUN apt-get update && \
    apt-get install -y libzip-dev && \
    docker-php-ext-install pdo_mysql

# Скопированы файлы сайта в рабочую директорию
COPY site /var/www/html