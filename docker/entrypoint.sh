#!/bin/sh
set -e

echo "entrypoint: starting osTicket container init"

# The include/ and attachments/ dirs are declared as volumes, so a fresh
# named volume mounted over them arrives empty. Reseed it from the image
# on first run so the setup wizard has ost-config.php to write into.
if [ ! -f /var/www/html/include/ost-config.php ] && [ -f /var/www/html/include/ost-sampleconfig.php ]; then
    echo "entrypoint: ost-config.php missing, seeding from ost-sampleconfig.php"
    cp /var/www/html/include/ost-sampleconfig.php /var/www/html/include/ost-config.php
    chmod 0666 /var/www/html/include/ost-config.php
else
    echo "entrypoint: ost-config.php already present, skipping seed"
fi

echo "entrypoint: fixing ownership of include/ and attachments/"
chown -R www-data:www-data /var/www/html/include /var/www/html/attachments 2>/dev/null || true

echo "entrypoint: handing off to CMD: $*"
exec "$@"
