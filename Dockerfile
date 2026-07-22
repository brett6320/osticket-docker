ARG PHP_BASE=8.1-apache
FROM php:${PHP_BASE}

# GA release tag from https://github.com/osTicket/osTicket/releases (non-prerelease)
ARG OSTICKET_VERSION=v1.18.4

RUN apt-get update && apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libicu-dev \
        libc-client-dev \
        libkrb5-dev \
        libzip-dev \
        unzip \
        ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-configure imap --with-kerberos --with-imap-ssl \
    && docker-php-ext-install -j"$(nproc)" \
        gd \
        intl \
        imap \
        mysqli \
        opcache \
        zip \
    && pecl install apcu \
    && docker-php-ext-enable apcu \
    && a2enmod rewrite headers expires

COPY docker/php.ini /usr/local/etc/php/conf.d/osticket.ini

RUN curl -fsSL "https://github.com/osTicket/osTicket/releases/download/${OSTICKET_VERSION}/osTicket-${OSTICKET_VERSION}.tar.gz" -o /tmp/osticket.tar.gz \
    && mkdir -p /usr/src/osticket \
    && tar -xzf /tmp/osticket.tar.gz -C /usr/src/osticket \
    && rm /tmp/osticket.tar.gz \
    && rm -rf /var/www/html \
    && mv /usr/src/osticket/upload /var/www/html \
    && rm -rf /usr/src/osticket \
    && cp /var/www/html/include/ost-sampleconfig.php /var/www/html/include/ost-config.php \
    && chown -R www-data:www-data /var/www/html \
    && find /var/www/html -type d -exec chmod 755 {} \; \
    && find /var/www/html -type f -exec chmod 644 {} \; \
    && chmod 0666 /var/www/html/include/ost-config.php

COPY docker/entrypoint.sh /usr/local/bin/osticket-entrypoint
RUN chmod +x /usr/local/bin/osticket-entrypoint

VOLUME /var/www/html/include
VOLUME /var/www/html/attachments

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s \
    CMD curl -fsS -o /dev/null http://localhost/ || exit 1

ENTRYPOINT ["osticket-entrypoint"]
CMD ["apache2-foreground"]
