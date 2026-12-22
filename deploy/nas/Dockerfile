FROM php:8.4-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends fonts-dejavu-core libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev poppler-utils \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j4 pdo_mysql gettext gd zip \
    && php -m | grep -qx mbstring \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY . /var/www/html
COPY deploy/nas/apache.conf /etc/apache2/conf-enabled/imathas.conf
COPY deploy/nas/config.php /var/www/html/config.php
COPY deploy/nas/bootstrap.php /opt/imathas/bootstrap.php

RUN for page in infoheader loginpage newinstructor; do cp "$page.php.dist" "$page.php"; done \
    && install -d -o www-data -g www-data assessment/qimages admin/import course/files filter/graph/imgs filestore privfilestore \
    && chown www-data:www-data assessment/qimages admin/import course/files filter/graph/imgs filestore privfilestore
