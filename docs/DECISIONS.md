# Décisions métier

**État actuel.** Le niveau 1 couvre le modèle, les contraintes en base, les fixtures et le back-office de gestion. Le verrouillage des unités décrit ci-dessous est en place. Les exemples de réception, de fabrication, d’inventaire et de réservation illustrent les données de démonstration. La réception des achats, la validation des lignes avec réservation ainsi que la confirmation des fabrications et le débit au service, ainsi que la validation des inventaires du niveau 2 sont disponibles en console.

**Fonctionnement cible.** L’annulation reste à automatiser. Les écrans de suivi cuisine, les alertes de marge et les droits du gérant restent à implémenter.

### 1 décembre 2026 — Achats et stock

- Un fournisseur est lié aux articles par ses achats et leurs lignes. Un achat est réceptionné en une fois. Chaque ligne réceptionnée peut être liée à une seule entrée de stock.
- Les achats conservent l’unité et le montant de la facture en DH. Les mouvements utilisent l’unité de référence de l’article. Un achat de farine en kilogrammes produit ainsi une entrée exprimée en grammes. Le coût unitaire est exprimé en DH par unité de référence.
- Le stock théorique est le solde des mouvements enregistrés. Le stock physique est la quantité relevée lors du comptage. Le disponible correspond au stock théorique moins les réservations actives. Une réservation ne crée aucun mouvement. Il y a une réservation par portion et par article.
- Un inventaire conserve un relevé théorique et une quantité comptée par article. Un écart peut générer un seul mouvement d’ajustement. Une fabrication conserve la recette utilisée et la quantité réellement produite. Ses consommations et sa production sont des mouvements distincts.
- Chaque mouvement rattache au plus une source. Une perte est une sortie motivée, avec une réservation associée si elle concerne une portion commandée. Les sorties du service figent le coût matière de la portion.
- La commande de la table 4 reste en brouillon. La table 5 illustre une commande validée, avec les réservations d’une portion de bolognaise et sans sortie de stock avant le service.

### Disponibilité, réservation et service

1. La disponibilité tient compte des commandes déjà réservées. Le stock disponible est égal au stock théorique enregistré moins les réservations actives. À la validation d’un plat ou d’une formule, l’application vérifie que tous les composants nécessaires sont disponibles et les réserve ensemble, dans une transaction avec verrouillage des articles concernés. Si un ingrédient manque, la ligne ne peut pas être confirmée comme disponible.
2. Si les composants disponibles permettent de fabriquer une préparation manquante, la ligne reste en attente et affiche « Disponible après fabrication ». Après enregistrement du rendement réel, l’application réévalue ses besoins en donnant la priorité aux réservations existantes. La cuisine démarre la préparation des plats lorsque tous les besoins de la ligne sont réservés et couverts par le stock. Par exemple, si l’inventaire révèle qu’il reste 200 g de pâtes cuites alors que 250 g sont déjà réservés, il manque 50 g pour la première commande. Si une deuxième commande demande 250 g, il faut fabriquer 300 g pour couvrir les deux commandes.
3. La cuisine suit chaque plat et le serveur confirme le service de la formule en une seule action. Chaque plat commandé a son propre statut. Le cuisinier confirme que la formule est prête lorsque tous ses plats le sont. Le serveur peut alors les marquer comme servis ensemble.
4. Au service, l’application débite les quantités réservées à la validation, calculées selon la recette en vigueur à ce moment-là. Une modification de la recette s’applique aux prochaines validations. Si une bolognaise a réservé 250 g de pâtes cuites, l’application déduit ces 250 g quand le serveur clique sur « Servir ». Le cuisinier peut utiliser une portion calibrée sans peser chaque assiette. L’enregistrement des sorties, la clôture des réservations, le passage au statut « servi » et l’enregistrement du coût matière se font dans une même transaction. Un deuxième clic ne crée aucune sortie supplémentaire.
5. L’inventaire rapproche le stock théorique du stock réellement compté. Par exemple, avec 1 000 g au départ et trois portions standard de 250 g servies, l’application estime qu’il reste 250 g. Si le gérant compte 230 g, la validation de l’inventaire enregistre un ajustement de −20 g. S’il n’y a eu aucun mouvement entre le comptage et sa validation, le nouveau solde est de 230 g. Les coûts des plats déjà servis restent figés.
6. Le coût matière de chaque portion est figé au service. Le gérant décide du prix de vente et l’application l’informe des variations de marge estimée. Une bolognaise servie à 55 DH avec un coût matière de 18 DH garde une marge de 37 DH. Si le coût estimé des prochaines portions passe à 22 DH, leur marge estimée passe à 33 DH tant que le gérant maintient le prix à 55 DH.

### Unités, achats et fabrication

- Chaque article a une unité de référence (g, ml ou pièce). La ligne d’achat conserve la quantité et l’unité indiquées sur la facture. À la réception, l’application convertit la quantité dans l’unité de référence avant de l’ajouter au stock. Par exemple, 5 kg de farine donnent une entrée de 5 000 g.
- L’application verrouille l’unité d’un ingrédient utilisé dans une recette, un achat, un inventaire, une réservation ou un mouvement de stock, ou dont le coût moyen est renseigné. Un ingrédient sans ces usages peut changer d’unité. Le nom reste modifiable. L’unité d’une préparation est fixée à sa création.
- Chaque ligne d’achat réceptionnée génère une seule entrée de stock. Une seconde confirmation de la même réception ne crée aucune entrée supplémentaire. La réception actualise le coût moyen pondéré de l’article en tenant compte du stock restant et de la quantité reçue. Par exemple, avec 5 kg de farine à 10 DH/kg déjà en stock et 5 kg reçus à 12 DH/kg, le nouveau coût moyen est de 11 DH/kg.
- Une fabrication consomme des composants et ajoute la quantité réellement produite. À la validation, l’application enregistre les sorties des composants utilisés et l’entrée de la préparation obtenue. Le rendement prévu sert à planifier la fabrication. Le cuisinier renseigne le rendement réel pour l’ensemble du lot après cuisson.
- Le coût matière unitaire du lot est calculé à partir du rendement réel. L’application valorise les composants consommés à leur coût moyen pondéré au moment de la fabrication, puis divise le coût total par la quantité réellement produite. Par exemple, 500 g de pâtes sèches coûtant 10 DH donnent 1 000 g de pâtes cuites. Le lot coûte donc 0,01 DH/g, soit 2,50 DH pour une portion standard de 250 g. Ce montant entre dans le coût matière du plat et le gérant fixe son prix de vente.

### Carte, menus et recettes

- Une formule fixe est une composition de plats vendue à un prix unique. Une LigneCommande correspond à un plat commandé seul ou à une formule fixe. Par exemple, une formule composée d’une verrine, d’une bolognaise et d’une mousse au chocolat apparaît sur la facture sous une seule ligne à 95 DH. La version actuelle propose des formules fixes. Si des menus au choix sont ajoutés plus tard, les plats choisis par le client seront enregistrés dans la commande.
- La cuisine suit chaque portion séparément. À la validation de la commande, chaque portion de la formule devient un PlatCommande. L’application y fige le nom du plat et son prix à la carte au moment de la validation. La cuisine peut ainsi marquer chaque plat comme prêt individuellement.
- Le prix de la formule est réparti entre ses plats pour calculer leur marge matière. L’application attribue à chaque portion une part du prix facturé, au prorata de son prix à la carte. Si la somme des prix à la carte est nulle, elle répartit le prix à parts égales. Elle arrondit chaque part au centime inférieur, puis attribue les centimes restants aux parts ayant les plus grands restes. En cas d’égalité, les portions sont départagées selon leur ordre enregistré à la validation. La somme des parts est ainsi exactement égale au prix facturé. Par exemple, si les trois plats valent 25 DH, 55 DH et 25 DH à la carte, les 95 DH de la formule se répartissent en 22,62 DH, 49,76 DH et 22,62 DH. Avec un coût matière de 18 DH, la bolognaise dégage une marge matière de 31,76 DH dans cette formule.
- Une préparation de base est stockée et peut être réutilisée dans plusieurs plats. Chaque préparation possède une seule recette de fabrication, qui définit ses composants et son rendement prévu. Par exemple, la recette prévoit 1 100 g de pâtes cuites à partir de 500 g de pâtes sèches. À la fabrication, l’application déduit les pâtes sèches et ajoute la quantité réellement obtenue au stock de pâtes cuites. Au service, la bolognaise déduit 250 g de pâtes cuites et les pâtes aux champignons 230 g, selon leurs recettes respectives.

### Annulation, pertes et inventaire

- Une annulation avant service clôture les réservations et libère les quantités encore utilisables. Par exemple, si une bolognaise est annulée avant préparation, les 250 g de pâtes cuites qui lui étaient réservés redeviennent disponibles pour une autre commande. La libération de la réservation ne crée aucun mouvement de stock.
- Les quantités jetées sont enregistrées comme pertes. Si la bolognaise est annulée après préparation et avant le service, l’application enregistre une perte uniquement pour les quantités jetées qui n’ont pas encore été débitées. Chaque mouvement de perte indique son motif, par exemple une casse, une péremption ou une erreur en cuisine. Une quantité déjà déduite du stock ne peut pas être déduite une seconde fois.
- L’inventaire compare le stock théorique au stock réellement compté. L’application conserve les deux quantités par article au moment du comptage. À la validation, l’application ajoute au solde courant l’écart calculé au comptage (`quantité comptée − stock théorique au comptage`). Les mouvements intervenus depuis le comptage sont préservés. Une ligne d’inventaire produit au plus un mouvement d’ajustement, lorsque son écart est non nul. Par exemple, avec 5 000 g de farine en stock théorique et 4 900 g réellement comptés, l’ajustement est de −100 g. Le coût matière des plats déjà servis reste inchangé.
- Une sortie est bloquée si elle ferait passer le stock sous zéro. Le disponible, calculé en soustrayant les réservations actives du stock enregistré, peut toutefois devenir négatif après un inventaire. Par exemple, s’il reste 200 g de pâtes cuites et que 250 g sont déjà réservés, le disponible est de −50 g. L’application signale le manque, donne la priorité à la réservation existante et laisse les nouvelles demandes concernées en attente jusqu’à ce qu’un réapprovisionnement ou une fabrication couvre les besoins.

## Niveau 2

### Réception des achats

- Un achat déjà livré peut passer directement de **Brouillon** à **Réceptionné**.
- Un achat passé auprès d’un fournisseur peut passer de **Commandé** à **Réceptionné** à la livraison.
- Dans les deux parcours, le stock augmente uniquement à la confirmation de la réception.
- La confirmation se fait en console pour un achat existant, avec au moins une ligne et une date de réception au plus tôt à la date d’achat. Un achat annulé est refusé. Relancer la commande sur un achat déjà réceptionné conserve aussi sa date, son stock et son coût moyen.
- Seules les unités compatibles sont admises : kg vers g, L vers ml, et g, ml ou pièce vers la même unité. Les quantités doivent être strictement positives, avec au plus trois décimales, et rester représentables après conversion. Le montant de la ligne est positif ou nul, avec au plus deux décimales.
- La réception verrouille l’achat, puis les articles concernés dans l’ordre croissant de leurs identifiants. Le statut, la date, les mouvements et les coûts moyens sont enregistrés dans une même transaction. Toute erreur annule l’ensemble de la réception.
- Chaque entrée est valorisée au montant de sa ligne divisé par sa quantité convertie. Le coût moyen pondéré est calculé par article en additionnant la valeur du stock restant et les montants de toutes ses lignes reçues, puis en divisant par la quantité totale après réception. Les coûts unitaires sont arrondis à six décimales. Si le stock restant est nul, seule la nouvelle réception détermine le coût moyen.
- Si le stock restant est positif sans coût moyen renseigné, sa valeur est reconstruite à partir des quantités signées et des coûts unitaires des mouvements. La réception est refusée si un coût de mouvement manque, si la valeur reconstruite est négative ou si le solde de stock est négatif.

### Disponibilité et réservation des lignes

- La commande console valide une ligne en brouillon, pour un plat seul ou une formule. La commande devient validée quand toutes ses lignes le sont. Une ligne déjà validée conserve ses portions et ses réservations lors d’une nouvelle confirmation.
- Les quantités d’un même article sont regroupées par portion, puis additionnées sur toute la ligne pour le contrôle de disponibilité. Une préparation stockée est réservée comme article de stock. Ses propres composants ne sont pas réservés par la validation du plat.
- En cas de manque, aucune portion ni réservation n’est créée. La ligne reste en brouillon si la fabrication des préparations manquantes ne suffit pas à couvrir ses besoins ou si les composants nécessaires ne sont pas disponibles.
- Les éléments d’une formule sont parcourus dans l’ordre de leurs identifiants de composition. Les portions sont enregistrées dans cet ordre, qui sert à départager les restes égaux lors de la répartition du prix facturé.

### Fabrications et réévaluation du disponible

- Une ligne passe en attente si tous les manques concernent des préparations dont les composants sont déjà disponibles en stock. L’application vérifie les besoins directs de la ligne et les besoins cumulés des lots entiers calculés au rendement prévu. Les composants de fabrication ne sont pas réservés à cette étape.
- La console enregistre le rendement réel d’un lot, puis le confirme par son identifiant. La confirmation verrouille le lot puis ses articles par identifiant croissant. Elle consomme une fois les quantités de la recette et ajoute le rendement réel dans la même transaction. Les composants doivent rester disponibles après déduction des réservations actives et avoir un coût moyen renseigné. Le mouvement de production identifie un lot déjà confirmé.
- Le coût du mouvement de production est le coût total des composants divisé par le rendement réel, arrondi à six décimales. Le coût moyen de la préparation tient aussi compte de la valeur du stock restant, reconstruite via les mouvements valorisés si son coût moyen est absent.
- Après la transaction de fabrication, l’application réévalue les lignes en attente dans l’ordre de leurs identifiants. Chaque ligne est validée dans sa propre transaction et ses besoins sont réservés ensemble si le disponible, après les réservations existantes, les couvre entièrement. Une ligne insuffisamment couverte reste en attente. Relancer la confirmation permet de relancer cette réévaluation sans recréer de mouvement.

### Débit du stock au service

- La console permet de marquer chaque portion prête, puis de confirmer manuellement la ligne en cuisine. Le service exige une commande validée et une ligne confirmée. Une seule action sert toutes les portions de la ligne. La commande devient servie quand toutes ses lignes le sont.
- L’application verrouille la ligne, la commande et les articles concernés. Elle compare le total des sorties par article au solde des mouvements, puisque les quantités à débiter sont déjà réservées. Chaque réservation active de la ligne produit une seule sortie et passe à `CONSOMMEE`. La recette actuelle n’intervient pas dans ce calcul.
- Si le stock est insuffisant pour couvrir toutes les réservations actives, les plus anciennes sont prioritaires pour chaque article. L’ordre d’enregistrement est donné par l’identifiant croissant de la réservation, attribué lors de son insertion sous le verrou de l’article. Pour servir une ligne, le stock doit couvrir toutes ses réservations et les réservations actives des autres lignes enregistrées avant sa dernière réservation pour le même article. Pour une formule, ce contrôle doit passer pour chaque article avant la première sortie.
- Le coût de chaque sortie est le coût moyen pondéré de l’article au service. Si ce coût manque, l’application le reconstitue à partir des mouvements valorisés et l’enregistre. Si la valorisation reste inconnue ou hors limites, elle refuse le service. Le coût de la portion est la somme des quantités réservées multipliées par leurs coûts unitaires, arrondie à six décimales.
- Les sorties, les réservations consommées, les statuts, la date de service et les coûts figés sont enregistrés ensemble. Une seconde confirmation conserve les mouvements, la date et le coût déjà enregistrés.

### Validation des inventaires

- La console valide par identifiant un inventaire en brouillon contenant au moins une ligne. L’application verrouille l’inventaire puis les articles à ajuster par identifiant croissant. Le statut et les mouvements sont enregistrés dans une seule transaction. Une confirmation répétée conserve le résultat de la première.
- Chaque mouvement est daté de la validation et rattaché à la ligne de comptage. Il reprend le coût moyen de l’article s’il est connu. La validation ne recalcule pas ce coût. Une sortie qui rendrait le stock théorique négatif annule toute la validation. Les réservations restent actives même si le disponible devient négatif.

## Niveau 3

### Connexion et rôles

- Symfony Security authentifie les comptes par e-mail et mot de passe haché avec le hasher `auto`. L’e-mail des comptes créés est normalisé et soumis à une contrainte d’unicité. Un utilisateur historique sans identifiants reste dans la base avec ses commandes et ne peut pas se connecter.
- Chaque compte a un seul rôle métier. Le gérant accède au back-office, le serveur à `/salle` et la cuisine à `/cuisine`. Les règles Symfony protègent les URL directes. Après la connexion, l’application redirige vers l’espace du rôle et adapte les liens visibles.
- La connexion et la déconnexion par POST utilisent des jetons CSRF de session. Symfony renouvelle l’identifiant à la connexion et invalide la session à la déconnexion. Les sessions applicatives sont stockées dans `var/sessions/<environnement>/`, hors des fichiers publics et de Git. Le navigateur reçoit l’identifiant dans un cookie HttpOnly et SameSite=Lax, avec Secure obligatoire en production.
- Symfony limite les tentatives après cinq échecs par minute pour un même identifiant et une même IP. Le message public est identique pour un compte inconnu, un mauvais mot de passe ou un compte inactif.
- La commande `app:utilisateur:creer-gerant` crée le premier gérant actif avec une saisie masquée. En dev et test, les fixtures activent les trois comptes de démonstration uniquement si `RESTAURANT_DEMO_PASSWORD` est fourni localement. Les adresses sont serveur@restaurant.example, cuisine@restaurant.example et gerant@restaurant.example. Pour mettre à jour une base de démonstration existante, charger les fixtures avec `--append`.

### Création des comptes employés

- Seul un gérant peut créer un compte depuis /admin/utilisateurs. La création exige un POST protégé par CSRF, un nom, une adresse e-mail normalisée et unique, ainsi que le rôle Serveur ou Cuisine.
- L’application génère un mot de passe temporaire aléatoire et stocke son hachage. La réponse de création l’affiche une seule fois au gérant et interdit sa mise en cache. Le gérant le transmet en privé. Le profilage Symfony est désactivé pour les POST de création et de changement de mot de passe.
- Le compte doit choisir un mot de passe différent avant d’accéder aux pages et actions métier. Le contrôle est appliqué côté serveur avant l’exécution des contrôleurs. Le changement exige un jeton CSRF. L’application remplace le hachage, lève l’obligation et ferme la session pour demander une nouvelle connexion.

### Désactivation et réinitialisation des comptes

- Le gérant peut désactiver un compte Serveur ou Cuisine depuis Utilisateurs. Le compte reste en base avec ses commandes historiques. Les actions individuelles exigent un POST et un jeton CSRF propre à l’action et au compte.
- Le gérant peut réinitialiser le mot de passe d’un employé actif. Un nouveau mot de passe temporaire aléatoire est affiché une seule fois dans une réponse no-store, hors profilage. Seul son hachage est sauvegardé. L’employé doit le remplacer par le parcours de première connexion.
- Symfony recharge le compte à la prochaine requête protégée. La comparaison du compte rechargé refuse une session si le compte est inactif ou si son hachage a changé. Le UserChecker refuse aussi les nouvelles connexions d’un compte inactif.
- La commande app:utilisateur:recuperer-gerant remplace par saisie masquée le mot de passe d’un gérant actif identifié par son e-mail. Elle conserve le compte et révoque les anciennes sessions suivant la même règle.

### Règles communes pour les nouveaux mots de passe

- Le changement après un mot de passe temporaire, la création du premier gérant et la récupération d’un gérant appliquent les mêmes contrôles avant le hachage. Le mot de passe doit contenir 12 à 72 octets et ne peut pas être composé uniquement d’espaces ou contenir un octet nul. Les règles existantes de non-réutilisation continuent de s’appliquer.
- La liste de refus locale et versionnée couvre une sélection de mots de passe courants, dont password1234, des suites numériques et des variantes liées au restaurant. La comparaison ignore la casse ASCII et les espaces en bordure. Cette liste fonctionne hors ligne et couvre uniquement ses entrées. La recherche dans les fuites publiques via Have I Been Pwned est reportée.

### Prise de commande en salle

- Un serveur actif peut créer un brouillon en indiquant un numéro de table positif. Seul l’auteur consulte, modifie et valide ce brouillon. Les serveurs actifs peuvent consulter les commandes validées ou servies. Les actions de modification exigent un POST et un jeton CSRF.
- Chaque ligne représente un plat ou un menu fixe. Le prix est repris de la carte côté serveur à l’ajout de la ligne. Seules les lignes encore en brouillon peuvent être retirées par l’auteur.
- La validation en salle applique les règles de stock du niveau 2 aux lignes dans une même transaction. Une rupture qui empêche la validation annule les changements de cette tentative et affiche la cause. Une ligne réalisable après fabrication affiche « Disponible après fabrication ». Les autres lignes couvertes peuvent être réservées dans cette même validation et la commande reste en brouillon jusqu’à ce que toutes ses lignes soient validées.

### Suivi cuisine et service en salle

- Le Kanban présente une carte par commande ayant des lignes réservées à servir. Il affiche les portions regroupées par plat. La fiche détaille chaque portion, y compris dans les menus fixes. Une commande passe en préparation quand la cuisine lance le travail ou marque une première portion prête.
- La cuisine confirme ensemble les lignes réservées encore à servir, dans une transaction. Chaque portion concernée doit être prête. Une préparation encore en attente de fabrication est affichée à part. Le service reste bloqué tant que la commande entière n’est pas validée.
- Tout serveur actif peut servir une ligne confirmée d’une commande validée, quel que soit son auteur. Le bouton appelle le service transactionnel du niveau 2 pour débiter les réservations, servir toutes les portions de la ligne et figer leur coût matière. Une seconde confirmation conserve le résultat. Les actions cuisine et salle sont protégées par rôle, POST et CSRF.

### Tableau de bord du gérant

- Le tableau de bord est réservé au Gérant. Il cumule par plat les portions servies, y compris celles des menus fixes. Il utilise le nom actuel du plat et classe les ventes par nombre de portions décroissant, puis par nom. Les brouillons et les portions en préparation sont exclus.
- La marge matière cumulée additionne la part facturée moins le coût matière figé au service pour chaque portion. Si une portion servie n’a aucun coût enregistré, la marge du plat est signalée comme incomplète.
- Le gérant peut définir ou effacer un seuil dans la fiche de chaque ingrédient. Il le saisit dans l’unité de référence sélectionnée, par exemple 1 000 g pour 1 kg. Les seuils sont facultatifs et les ingrédients existants n’en reçoivent aucun à la migration.
- Le disponible reprend le stock théorique moins les réservations actives. Lorsque le disponible est strictement inférieur au seuil, le tableau affiche le disponible, le seuil et leur différence dans l’unité de référence. À égalité, aucune suggestion n’apparaît. La quantité manquante indique ce qu’il faut ajouter pour atteindre le seuil. Le gérant décide quoi commander.

### 2 décembre 2026 — Catégories de plats et d’ingrédients

- Deux catégories distinctes classent la carte et les ingrédients. Les relations sont facultatives. Seuls les articles de type ingrédient peuvent recevoir une catégorie de stock.
- En salle, « Tous » inclut les plats sans catégorie et les menus. Les catégories filtrent les plats et « Menus » affiche les menus fixes. Le filtre agit sur le sélecteur de la commande ouverte sans modifier la table ni les lignes.
- Dans les recettes, le filtre par catégorie se combine avec la recherche par nom. Les ingrédients sans catégorie et les préparations maison ont chacun un filtre. Les composants sélectionnés et les quantités saisies restent en place.

## Niveau 4 — Open Food Facts et allergènes

### 4 décembre 2026 — Rattachement et calcul

- **Le code-barres est porté par l’ingrédient**, pas par la ligne d’achat. Le plat a besoin d’une réponse stable : « quels allergènes contient la farine que j’utilise ? ». Hypothèse : le restaurant achète un même produit pour un ingrédient donné. Changer de produit, c’est changer le code-barres, et les allergènes de l’ancien produit sont alors effacés.
- Le code est contrôlé à la saisie : 8, 12, 13 ou 14 chiffres avec une clé GTIN valide. Deux ingrédients ne peuvent pas partager un même code. Une préparation n’a pas de code-barres : elle hérite des allergènes de sa recette.
- **Les allergènes suivis sont les 14 allergènes réglementaires** (règlement UE 1169/2011), identifiés par les étiquettes d’Open Food Facts (`en:gluten`, `en:milk`…).
- Les allergènes d’un plat sont l’union de ceux de ses ingrédients, en parcourant les préparations de base (sauces, pâtes, fonds…) à toute profondeur. Un menu « au choix » affiche « peut contenir » : l’union des allergènes de tous ses plats.
- L’appel réseau se fait hors transaction (délai de 5 s, 10 s maximum). L’écriture se fait ensuite sous verrou, et seulement si le code-barres n’a pas changé entre-temps. Une panne d’Open Food Facts ne modifie jamais l’ingrédient.
- La lecture se déclenche depuis la page « Allergènes » de l’ingrédient, ou avec `app:allergenes:synchroniser`, lancée au démarrage Docker. Sans réseau, l’application démarre quand même.

### Question à trancher — Information allergène absente ou incohérente

Nous avons constaté ces cas sur l’API réelle le 4 décembre 2026 :

- `6111242100817`, « Le Lait demi écrémé » : ingrédients marqués complets, mais **aucun** allergène déclaré, alors que c’est du lait.
- `3017620422003`, Nutella : allergènes lait, fruits à coque et soja, mais ingrédients résumés à « sugar, palm oil ».
- `2000000000008` : « product found », mais une fiche vide.

D’où la règle : **une absence d’information n’est jamais lue comme une absence d’allergène.** Chaque ingrédient a l’un de ces statuts :

| Statut | Quand | Effet sur la carte |
| --- | --- | --- |
| Non renseigné | Pas de code-barres, ou fiche pas encore lue | Plat « allergènes à vérifier » |
| À vérifier | Code inconnu, liste vide, ingrédients incomplets ou étiquette non reconnue (le motif est conservé) | Allergènes connus affichés + « à vérifier » |
| Open Food Facts | Fiche complète, liste non vide et entièrement reconnue | Liste affichée comme complète |
| Validé par le gérant | Le gérant coche la liste, éventuellement vide (« aucun allergène » confirmé) | Liste affichée comme complète |

- Un plat n’est affiché « complet » que si **tous** ses ingrédients ont un statut fiable. Sinon, la carte montre les allergènes déjà connus **et** le badge « Allergènes à vérifier ». Les ingrédients en cause sont listés dans le back-office.
- Une étiquette inconnue (par exemple `fr:lait-de-chamelle`) rend la fiche « à vérifier », sans perdre les allergènes reconnus.
- **La validation du gérant prime** : une nouvelle lecture d’Open Food Facts ne l’écrase pas. C’est lui qui engage le restaurant auprès des clients.
- Les produits frais sans emballage (œufs, poisson, farine en vrac…) n’ont pas de fiche : le gérant déclare leurs allergènes. Les fixtures simulent cette déclaration. Elles laissent volontairement « Pain burger » et « Vinaigre » non renseignés pour montrer le cas « à vérifier ».
- Limite assumée : les traces (« peut contenir », `traces_tags`) ne sont pas encore affichées.

## Niveau 5 — Installation et démonstration

Docker Compose exécute PHP-FPM, Nginx et MySQL. Au démarrage, l’application
vérifie la base ciblée, applique les migrations et charge les fixtures en
mode ajout sur une base de démonstration vide. Le volume MySQL conserve
les données au redémarrage. PHPUnit utilise une base distincte.

L’activité est déterministe pour une même fenêtre de 30 jours. Les réceptions,
fabrications, services et inventaires passent par les services existants avec
leurs dates historiques. Les ventes de menus dépendent des portions servies
et des coûts figés. La dernière journée conserve des commandes en cours.
Les pertes indépendantes utilisent un mouvement motivé et un disponible
suffisant. Les statuts d’annulation de commande et de libération de réservation
existent dans le modèle, dont le parcours d’annulation reste à livrer.


### Présentation des espaces

- Les espaces partagent une palette terracotta, gris froid et blanc et une typographie Poppins. Le gérant utilise une barre latérale commune et les équipes de salle et de cuisine un en-tête dédié. La connexion utilise une illustration dédiée.
- Le catalogue en salle présente plats et menus sous forme de cartes. Le récapitulatif affiche les lignes, les quantités et le total des prix facturés. Le détail cuisine affiche la progression par portion. Le libellé « Prête à servir » distingue une commande confirmée en cuisine dont le service peut être lancé en salle.
- Les filtres de salle s’appliquent aux cartes du catalogue. Dans les recettes, les filtres restent indépendants des valeurs du formulaire en cours.
- En salle, le catalogue affiche un aperçu du stock calculé par le service de validation. La validation relit le stock sous verrou avant de réserver. Les boutons de quantité ajoutent ou retirent des lignes de brouillon existantes et regroupent leur affichage par article et prix.
- Les onglets séparent la prise de commande, les brouillons du serveur, les commandes en cours et celles servies. La date affichée dans l'historique est celle du dernier service enregistré pour la commande.

## Niveau 5 — Installation et démonstration

Docker Compose exécute PHP-FPM, Nginx et MySQL. Au démarrage, l’application vérifie la base ciblée, applique les migrations et charge les fixtures en mode ajout sur une base de démonstration vide. Le volume MySQL conserve les données au redémarrage. PHPUnit utilise une base distincte.

L’activité est déterministe pour une même fenêtre de 30 jours. Les réceptions, fabrications, services et inventaires passent par les services existants avec leurs dates historiques. Les ventes de menus dépendent des portions servies et des coûts figés. La dernière journée conserve des commandes en cours.

Les pertes indépendantes utilisent un mouvement motivé et un disponible suffisant. Les statuts d’annulation de commande et de libération de réservation existent dans le modèle, dont le parcours d’annulation reste à livrer.