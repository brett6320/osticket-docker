ARG PHP_BASE=8.2-apache-bookworm
FROM php:${PHP_BASE}

# GA release tag from https://github.com/osTicket/osTicket/releases (non-prerelease)
ARG OSTICKET_VERSION=v1.18.4

RUN apt-get update && apt-get upgrade -y && apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libicu-dev \
        libzip-dev \
        libc-client2007e-dev \
        libkrb5-dev \
        unzip \
        ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-configure imap --with-kerberos --with-imap-ssl \
    && docker-php-ext-install -j"$(nproc)" \
        gd \
        imap \
        intl \
        mysqli \
        opcache \
        zip \
    && pecl install apcu \
    && docker-php-ext-enable apcu \
    && a2enmod rewrite headers expires

COPY docker/php.ini /usr/local/etc/php/conf.d/osticket.ini

RUN curl -fsSL "https://github.com/osTicket/osTicket/releases/download/${OSTICKET_VERSION}/osTicket-${OSTICKET_VERSION}.zip" -o /tmp/osticket.zip \
    && mkdir -p /usr/src/osticket \
    && unzip -q /tmp/osticket.zip -d /usr/src/osticket \
    && rm /tmp/osticket.zip \
    && rm -rf /var/www/html \
    && mv /usr/src/osticket/upload /var/www/html \
    && rm -rf /usr/src/osticket \
    && cp /var/www/html/include/ost-sampleconfig.php /var/www/html/include/ost-config.php \
    && chown -R www-data:www-data /var/www/html \
    && find /var/www/html -type d -exec chmod 755 {} \; \
    && find /var/www/html -type f -exec chmod 644 {} \; \
    && chmod 0666 /var/www/html/include/ost-config.php

# TOTP (authenticator app) 2FA backend, added since osTicket core only
# ships email-based 2FA. Registered against Staff2FABackend (agent panel).
COPY docker/2fa/class.totp2fa.php /var/www/html/include/class.totp2fa.php
COPY docker/vendor/qrcode.min.js /var/www/html/scp/js/qrcode.min.js
RUN sed -i "/require_once(INCLUDE_DIR\.'class\.2fa\.php');/a require_once(INCLUDE_DIR.'class.totp2fa.php');" \
        /var/www/html/include/class.auth.php \
    && grep -q "class.totp2fa.php" /var/www/html/include/class.auth.php \
    && chown www-data:www-data /var/www/html/include/class.totp2fa.php /var/www/html/scp/js/qrcode.min.js \
    && chmod 644 /var/www/html/include/class.totp2fa.php /var/www/html/scp/js/qrcode.min.js

COPY docker/entrypoint.sh /usr/local/bin/osticket-entrypoint
RUN chmod +x /usr/local/bin/osticket-entrypoint

VOLUME /var/www/html/include
VOLUME /var/www/html/attachments

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s \
    CMD curl -fsS -o /dev/null http://localhost/ || exit 1

ENTRYPOINT ["osticket-entrypoint"]
CMD ["apache2-foreground"]
