FROM php:8.1-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    libmariadb-dev tzdata \
    && docker-php-ext-install mysqli pdo pdo_mysql \
    && ln -sf /usr/share/zoneinfo/America/Boa_Vista /etc/localtime \
    && echo "America/Boa_Vista" > /etc/timezone \
    && apt-get clean && rm -rf /var/lib/apt/lists/* \
    && rm -rf /var/cache/apt/archives

ENV TZ=America/Boa_Vista

RUN a2enmod rewrite

COPY vendor /var/www/vendor
COPY public /var/www/html
COPY scr /var/www/scr
COPY config /var/www/config
COPY views /var/www/views

RUN echo '<FilesMatch "\\.(env|json|sql)$">\n  Deny from all\n</FilesMatch>' > /var/www/html/.htaccess \
    && chown -R www-data:www-data /var/www/html /var/www/scr /var/www/config /var/www/views /var/www/vendor \
    && chmod -R 750 /var/www/html /var/www/scr /var/www/config /var/www/views

WORKDIR /var/www/html

EXPOSE 80

USER www-data

CMD ["apache2-foreground"]
