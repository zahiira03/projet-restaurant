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

# Niveau 4 : lit les allergènes des ingrédients rattachés à un code-barres et pas encore renseignés.
# Sans réseau, l'application démarre quand même : les plats concernés restent « à vérifier ».
timeout 60 php bin/console app:allergenes:synchroniser --no-interaction \
    || echo "Open Food Facts indisponible : relancez plus tard « php bin/console app:allergenes:synchroniser »." >&2

chown -R www-data:www-data var
exec php-fpm
