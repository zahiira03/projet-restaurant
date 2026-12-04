# Gestion du restaurant

Application Symfony de gestion d’un restaurant de 60 couverts. Elle couvre la
carte et les recettes, les fournisseurs et achats, les stocks, la prise de
commande, la cuisine et le pilotage par le gérant.

- **Niveaux 1 et 2** — Modèle Doctrine, données de démonstration, réceptions,
  conversions, réservations, fabrications, service et inventaires.
- **Niveau 3** — Connexion par rôle, espaces Salle et Cuisine, back-office
  et tableau de bord du gérant.
- **Niveau 4** — Ingrédients rattachés à leur fiche Open Food Facts par
  code-barres. Les allergènes de chaque plat et menu s’affichent sur la carte
  en salle et dans le back-office, y compris ceux hérités des préparations de
  base. Une information absente ou incohérente est signalée « à vérifier » et
  le gérant tranche.
- **Niveau 5** — Installation Docker et démarrage de la démonstration.

Reste à faire : le parcours d’annulation de commande, et l’affichage des
traces (« peut contenir ») d’Open Food Facts, lues mais non exploitées.

Lancement local avec `docker compose up --build -d --wait`. Voir
[INSTALL.md](INSTALL.md) pour les comptes, la procédure et les commandes de test,
et [docs/DECISIONS.md](docs/DECISIONS.md) pour les règles métier.
