FROM php:8.2-fpm-alpine

WORKDIR /var/www

ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/

RUN set -xe \
    && apk --update add --no-cache nginx \
    && apk add --no-cache supervisor \
    && apk add --no-cache curl \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && chmod +x /usr/local/bin/install-php-extensions \
    && sync \
    && install-php-extensions pdo_mysql zip exif pcntl sockets memcached

# RUN usermod -u 1000 www-data && groupmod -g 1000 www-data

COPY --chown=www-data:www-data . /var/www

RUN set -xe \
    && cp docker/nginx.conf /etc/nginx/http.d/default.conf \
    && cp docker/supervisor.conf /etc/supervisord.conf \
    && cp docker/php.ini /usr/local/etc/php/conf.d/app.ini \
    && cp run.sh /usr/bin/run.sh \
    && chown -R www-data:www-data storage \
    && chmod -R g+rw storage \
    && composer install \
    && chmod a+x /usr/bin/run.sh 

# RUN chown -R www-data:www-data /var/www

EXPOSE 80
ENTRYPOINT ["sh", "/usr/bin/run.sh"]
