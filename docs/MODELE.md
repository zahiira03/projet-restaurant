# Modèle métier du restaurant

## Carte, commande et cuisine

```mermaid
classDiagram
direction TB
Utilisateur "1" -- "0..*" Commande : saisit
Commande "1" *-- "0..*" LigneCommande : contient
LigneCommande "0..*" --> "0..1" Plat : plat seul
LigneCommande "0..*" --> "0..1" Menu : formule fixe
Menu "1" *-- "1..*" CompositionMenu : contient
CompositionMenu "0..*" --> "1" Plat : propose
LigneCommande "1" *-- "0..*" PlatCommande : détaille
PlatCommande "0..*" --> "1" Plat : référence
Plat "0..1" --> "1" Recette : utilise
Plat "0..*" --> "0..1" CategoriePlat : classe
class CategoriePlat {
    nom
}
class Utilisateur {
    nom
    role
}
class Commande {
    numeroTable
    dateCreation
    statut
}
class LigneCommande {
    prixFacture
    statut
    statutCuisine
    dateConfirmationCuisine
    dateService
}
class Plat {
    nom
    prixCarte
}
class Menu {
    nom
    prixMenu
}
class CompositionMenu {
    quantite
}
class PlatCommande {
    nomPlatCommande
    statutCuisine
    prixReference
    partPrixFacture
    coutMatiereAuService
}
```

- Une ligne facture un plat ou une formule fixe. À la validation, chaque portion devient un `PlatCommande` avec son nom et son prix de référence figés.
- Si une préparation manque mais peut être fabriquée pour le service, la ligne affiche **« Disponible après fabrication »**. La cuisine démarre après réservation de tous ses besoins.
- Chaque plat a son statut. Le cuisinier confirme la formule quand tous les plats sont prêts. Le serveur les sert ensemble en un clic.
- Le prix facturé est réparti au prorata des prix de référence, ou à parts égales si leur somme est nulle. Les centimes sont répartis selon les plus grands restes pour retrouver le total facturé.

## Achats, recettes, fabrication et stock

```mermaid
classDiagram
direction TB
Fournisseur "1" -- "0..*" Achat : fournit
Achat "1" *-- "1..*" LigneAchat : contient
LigneAchat "0..*" --> "1" ArticleStock : achète
LigneAchat "0..1" -- "0..1" MouvementStock : entrée à réception
Recette "1" *-- "1..*" LigneRecette : contient
LigneRecette "0..*" --> "1" ArticleStock : consomme
ArticleStock "0..*" --> "0..1" CategorieIngredient : classe les ingrédients
class CategorieIngredient {
    nom
}
Recette "0..1" --> "0..1" ArticleStock : produit
Fabrication "0..*" --> "1" Recette : exécute
Fabrication "0..1" -- "0..*" MouvementStock : consomme et produit
Inventaire "1" *-- "1..*" LigneInventaire : contient
LigneInventaire "0..*" --> "1" ArticleStock : compte
LigneInventaire "0..1" -- "0..1" MouvementStock : ajuste
PlatCommande "1" -- "0..*" ReservationStock : engage
ReservationStock "0..*" --> "1" ArticleStock : réserve
ReservationStock "0..1" -- "0..1" MouvementStock : sortie au service ou perte
MouvementStock "0..*" --> "1" ArticleStock : modifie
class Fournisseur {
    nom
    contact
}
class Achat {
    dateAchat
    dateReception
    statut
}
class LigneAchat {
    quantiteAchetee
    uniteAchat
    montantAchat
}
class ArticleStock {
    nom
    type
    uniteReference
    coutMoyenPondere
    codeBarre
    allergenes
    statutAllergenes
    produitOpenFoodFacts
    motifVerificationAllergenes
}
class Recette {
    rendementPrevu
}
class LigneRecette {
    quantite
}
class Fabrication {
    date
    quantiteReellementProduite
}
class Inventaire {
    dateComptage
    statut
}
class LigneInventaire {
    quantiteTheorique
    quantitePhysique
}
class ReservationStock {
    quantiteReservee
    statut
}
class MouvementStock {
    date
    type
    variationQuantite
    coutUnitaire
    motifPerte
}
```

- Chaque recette décrit un plat ou la fabrication d’une préparation stockée. Chaque préparation a une seule recette de fabrication.
- Le disponible est le stock physique moins les réservations actives. À la validation, tous les besoins sont réservés ensemble, dans une transaction avec verrouillage des articles.
- La fabrication consomme les ingrédients disponibles et ajoute le rendement réel. Les réservations existantes sont prioritaires. La ligne en attente avance dès que tous ses besoins peuvent être réservés.
- Le service enregistre les sorties, fige le coût matière par plat et clôture les réservations dans une transaction. Un double clic ne crée aucune sortie supplémentaire.
- Une annulation libère le stock utilisable et enregistre une perte motivée pour les quantités jetées.
- Chaque ligne d’achat réceptionnée génère une entrée en unité de référence et actualise le coût moyen pondéré. Le coût unitaire d’une fabrication dépend du coût consommé et du rendement réel.
- L’inventaire fige le stock théorique au comptage. L’écart entre stock physique et théorique peut générer un ajustement par ligne.

**Exemple.** Avec 200 g de pâtes cuites en stock, 250 g déjà réservés et 250 g demandés, il faut produire au moins **300 g** pour débloquer la deuxième ligne.
