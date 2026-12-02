#!/bin/sh
set -eu
umask 0002

php docker/base-demo-vide.php --verifier-cible
php bin/console doctrine:migrations:migrate --no-interaction
if php docker/base-demo-vide.php; then
    php bin/console doctrine:fixtures:load --append --no-interaction
else
    status=$?
    [ "$status" -eq 10 ] || exit "$status"
fi

chown -R www-data:www-data var
exec php-fpm
