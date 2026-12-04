# Installation locale du restaurant

## Prérequis

Docker Engine ou Docker Desktop avec Docker Compose v2 ou v5. Sous Windows,
activez l’intégration WSL de Docker Desktop et lancez la commande depuis Ubuntu.
Prévoyez un accès réseau à Docker Hub et aux dépôts Composer au premier build.
Le port 8080 doit être libre.

## Depuis un dépôt fraîchement cloné

À la racine du dépôt, lancez :

```bash
docker compose up --build -d --wait
```

Ouvrez [le restaurant](http://127.0.0.1:8080/login). Aucun PHP, Composer ou MySQL
local n’est nécessaire. L’image installe les dépendances du fichier verrouillé
et les assets. Compose attend MySQL, puis l’application applique les migrations
et charge la démonstration automatiquement si la base métier est vide.
Le serveur web Nginx devient ensuite accessible.

| Rôle | Adresse | Arrivée |
| --- | --- | --- |
| Gérant | gerant@restaurant.example | Tableau de bord ou back-office |
| Cuisine | cuisine@restaurant.example | /cuisine |
| Serveur | serveur@restaurant.example | /salle |
| Second serveur | serveur-b@restaurant.example | /salle |
| Seconde cuisine | cuisine-b@restaurant.example | /cuisine |

Le mot de passe public de démonstration est **CuisineLocale-2026!**. Ces
identifiants servent à une installation locale. Le port HTTP est publié
uniquement sur l’interface de boucle locale. MySQL reste sur le réseau Compose.
Les variables modifiables et les valeurs d’exemple figurent dans
[.env.example](.env.example). Pour choisir un autre port, fournissez
`RESTAURANT_HTTP_PORT` avant le lancement.

## Arrêter, reprendre et vérifier

```bash
docker compose stop
docker compose up -d --wait
docker compose ps
docker compose exec app php bin/console doctrine:migrations:status
docker compose exec app php bin/console doctrine:schema:validate
docker compose exec app php bin/phpunit
```

PHPUnit utilise `restaurant_demo_test`, créée et autorisée dans le conteneur
MySQL au premier démarrage. Les fixtures de l’application sont chargées dans
`restaurant_demo`. La date d’installation fixe la fenêtre glissante du jeu
initial. Un redémarrage conserve les commandes et n’ajoute pas de données de
démonstration. Le répertoire de données MySQL appartient au volume du projet Compose.

## Allergènes et Open Food Facts

Au démarrage, l’application interroge Open Food Facts pour les ingrédients
rattachés à un code-barres et pas encore renseignés. L’API est gratuite et
sans clé. Sans accès à Internet, l’application démarre quand même : les plats
concernés restent « allergènes à vérifier ». Relancez la lecture plus tard :

```bash
docker compose exec app php bin/console app:allergenes:synchroniser
docker compose exec app php bin/console app:allergenes:synchroniser --tous
```

`--tous` relit aussi les fiches déjà lues. Les listes validées par le gérant
ne sont jamais remplacées. Dans le back-office, chaque ingrédient propose
l’action « Allergènes » : lire la fiche, voir le produit trouvé et valider la
liste à la main. Les tests n’appellent jamais le réseau : Open Food Facts y
est simulé (`tests/OpenFoodFacts/FausseApiOpenFoodFacts.php`).

## Repartir volontairement d’une base vide

Pour conserver les données existantes et ouvrir une seconde démonstration :

```bash
RESTAURANT_HTTP_PORT=8081 docker compose -p restaurant-seconde-demo up --build -d --wait
```

Pour supprimer **définitivement les deux bases du projet Compose actif**,
vérifiez d’abord son nom avec `docker compose ls` et exportez vos données
si nécessaire. Exécutez ensuite `docker compose down -v`, puis la commande
de lancement. Un simple `docker compose down` conserve les données.

## Dépannage

- **Port déjà utilisé** — Choisissez un port libre et relancez avec
  `RESTAURANT_HTTP_PORT=8081`.
- **MySQL ou l’application ne devient pas healthy** — Consultez
  `docker compose logs database app` et vérifiez l’espace disque et la connexion
  réseau. Une première compilation peut durer quelques minutes.
- **Accès refusé après changement de mot de passe MySQL** — Le mot de passe
  d’initialisation est pris en compte à la création du volume. Rétablissez la
  valeur d’origine ou administrez explicitement le compte MySQL existant.
- **La page de connexion refuse les identifiants de démo** — Vérifiez la base
  utilisée. Les mots de passe des comptes existants sont conservés au redémarrage.
- **Changements du code invisibles** — Reconstruisez l’image avec
  `docker compose up --build -d --wait`.

N’exécutez pas `doctrine:fixtures:load` sans `--append` sur une base à
conserver. Cette commande Doctrine peut purger la base avant d’exécuter les
fixtures. Le démarrage Docker emploie toujours `--append` et contrôle la cible
ainsi que la présence de données avant le chargement.
