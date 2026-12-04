<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\{Achat, ArticleStock, CategorieIngredient, CategoriePlat, Commande, Fabrication, Fournisseur, Inventaire, Menu, MouvementStock, Plat, Recette, Utilisateur};
use App\Enum\{Allergene, RoleUtilisateur, StatutAchat, StatutInventaire, StatutLigneCommande, TypeArticleStock, TypeMouvementStock, UniteAchat, UniteReference};
use App\Service\{ConfirmationFabrication, DisponibiliteStock, PriseCommandeSalle, ReceptionAchat, ServiceLigneCommande, ValidationInventaire};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ActiviteRestaurant
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReceptionAchat $reception,
        private readonly ConfirmationFabrication $fabrication,
        private readonly ValidationInventaire $inventaire,
        private readonly PriseCommandeSalle $salle,
        private readonly ServiceLigneCommande $service,
        private readonly DisponibiliteStock $stock,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.environment%')] private readonly string $environnement,
        #[Autowire('%env(RESTAURANT_DEMO_PASSWORD)%')] private readonly string $motDePasse,
    ) {
    }

    public function peutCharger(): bool
    {
        $db = $this->em->getConnection();
        if (!in_array($this->environnement, ['dev', 'test'], true)
            || !in_array($db->fetchOne('SELECT DATABASE()'), ['restaurant_demo', 'restaurant_demo_test'], true)) {
            throw new \LogicException('Les fixtures complètes exigent une base restaurant_demo ou restaurant_demo_test.');
        }

        foreach ([ArticleStock::class, Utilisateur::class, Commande::class, Achat::class, Inventaire::class, Plat::class, Recette::class, Fournisseur::class] as $entite) {
            if ($this->em->getRepository($entite)->count([]) !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, ArticleStock> $articles
     * @param array<string, Plat> $plats
     */
    public function charger(array $articles, array $plats, Menu $formule, Utilisateur $serveur): void
    {
        $fournisseurs = $this->fournisseurs();
        $recettes = $this->enrichirCarte($articles, $plats);
        $menus = [$formule, ...$this->menus($plats)];
        $serveurs = [$serveur, $this->employe('Nadia El Mansouri', 'serveur-b', RoleUtilisateur::SERVEUR)];
        $this->employe('Youssef Aït Ali', 'cuisine-b', RoleUtilisateur::CUISINE);
        $this->em->flush();

        $maintenant = new \DateTimeImmutable();
        $debut = $maintenant->setTime(0, 0)->modify('-29 days');
        $selection = [...array_values($plats), ...$menus];
        for ($jour = 0; $jour < 30; ++$jour) {
            $date = $debut->modify("+$jour days");
            $secondes = $jour === 29 ? $maintenant->getTimestamp() - $date->getTimestamp() : 21 * 3600;
            $heure = static fn (int $part): \DateTimeImmutable => $date->setTimestamp($date->getTimestamp() + intdiv($part * $secondes, 100));

            if ($jour % 3 === 0 || $jour === 29) {
                $this->receptionner($articles, $fournisseurs, $heure(35), $jour);
            }
            $this->produire($recettes, $heure(47), $jour);
            $this->commander($plats, $menus, $selection, $serveurs, $heure, $jour);

            if ($jour % 7 === 6 || $jour >= 28) {
                $this->compter($articles, $heure(96), $jour);
            }
        }

        foreach ([StatutAchat::BROUILLON, StatutAchat::COMMANDE, StatutAchat::ANNULE] as $statut) {
            $achat = new Achat($fournisseurs[2], $maintenant, $statut);
            $achat->ajouterLigne($articles['Cabillaud'], '3', UniteAchat::KG, '267.00');
            $this->em->persist($achat);
        }
        $brouillon = new Inventaire($maintenant, StatutInventaire::BROUILLON, 'Contrôle à poursuivre à la relève');
        foreach (['Farine', 'Œufs'] as $nom) {
            $article = $articles[$nom];
            $solde = $this->decimal($this->stock->soldeEnMilliUnites($article->getId()));
            $brouillon->ajouterLigne($article, $solde, $nom === 'Œufs' ? null : $solde, $nom === 'Œufs' ? 'Plateaux à compter' : 'Sac et réserve comptés');
        }
        $this->em->persist($brouillon);
        $this->em->flush();
    }

    private function fournisseurs(): array
    {
        $fournisseurs = [];
        foreach ([
            ['Ferme des Amandiers', 'ferme'], ['Boucherie du Cap', 'boucherie'],
            ['Marée du Port', 'maree'], ['Épicerie des Dunes', 'epicerie'],
            ['Laiterie des Collines', 'laiterie'], ['Conserverie des Jardins', 'conserverie'],
        ] as [$nom, $domaine]) {
            $fournisseur = new Fournisseur($nom, 'commandes@'.$domaine.'.example');
            $this->em->persist($fournisseur);
            $fournisseurs[] = $fournisseur;
        }

        return $fournisseurs;
    }

    private function employe(string $nom, string $adresse, RoleUtilisateur $role): Utilisateur
    {
        $employe = new Utilisateur($nom, $role);
        if ($this->motDePasse !== '') {
            $employe->activerConnexion($adresse.'@restaurant.example', $this->hasher->hashPassword($employe, $this->motDePasse));
        }
        $this->em->persist($employe);

        return $employe;
    }

    private function enrichirCarte(array &$articles, array &$plats): array
    {
        $categories = $this->em->getRepository(CategorieIngredient::class);
        $frais = $categories->findOneBy(['nom' => 'Fruits et légumes']) ?? new CategorieIngredient('Fruits et légumes');
        $this->em->persist($frais);
        foreach (['Gingembre', 'Amandes', 'Échalotes', 'Orange', 'Betterave', 'Aneth'] as $nom) {
            $article = new ArticleStock($nom, TypeArticleStock::INGREDIENT, $nom === 'Orange' ? UniteReference::PIECE : UniteReference::G);
            $article->definirCategorie($frais);
            // Produits frais sans code-barres : le gérant déclare lui-même les allergènes.
            $article->validerAllergenesParGerant($nom === 'Amandes' ? [Allergene::FRUITS_A_COQUE] : [], new \DateTimeImmutable('yesterday 09:00'));
            $this->em->persist($article);
            $articles[$nom] = $article;
        }
        foreach ($articles as $article) {
            if ($article->getType() === TypeArticleStock::INGREDIENT && $article->getSeuilReapprovisionnement() === null) {
                $article->definirSeuilReapprovisionnement(match ($article->getUniteReference()) {
                    UniteReference::G => '100', UniteReference::ML => '750', UniteReference::PIECE => '12',
                });
            }
        }

        $recettes = [
            [$this->em->getRepository(Recette::class)->findOneBy(['articleProduit' => $articles['Pâtes cuites']]), 1100, 5000],
        ];
        foreach ([
            ['Fond de légumes', 4400, 3500, ['Carottes' => '420', 'Oignons' => '210', 'Céleri' => '200']],
            ['Sauce tomate', 2900, 3000, ['Tomates concassées' => '2400', 'Fond de légumes' => '650', 'Ail' => '30']],
            ['Sauce bolognaise', 1850, 1700, ['Sauce tomate' => '1200', 'Bœuf haché' => '750']],
            ['Riz pilaf maison', 1600, 1600, ['Riz' => '600', 'Fond de légumes' => '1100']],
            ['Vinaigrette aux herbes', 680, 650, ['Huile d’olive' => '480', 'Vinaigre' => '160', 'Persil' => '25']],
        ] as [$nom, $rendement, $cible, $ingredients]) {
            $article = new ArticleStock($nom, TypeArticleStock::PREPARATION, UniteReference::G);
            $this->em->persist($article);
            $articles[$nom] = $article;
            $recette = $this->recette($articles, $ingredients, $article, (string) $rendement);
            $this->em->persist($recette);
            $recettes[] = [$recette, $rendement, $cible];
        }

        $categoriesPlats = [];
        foreach ([
            ['Pâtes à la sauce maison', 'Plats principaux', '52.00', ['Pâtes cuites' => '220', 'Sauce tomate' => '150']],
            ['Gratin de pâtes', 'Plats principaux', '66.00', ['Pâtes cuites' => '220', 'Sauce bolognaise' => '150', 'Mozzarella' => '35']],
            ['Salade du marché', 'Entrées', '36.00', ['Laitue' => '80', 'Betterave' => '55', 'Vinaigrette aux herbes' => '22']],
            ['Salade de carottes', 'Entrées', '32.00', ['Carottes' => '110', 'Orange' => '1', 'Vinaigrette aux herbes' => '18']],
            ['Poulet au riz pilaf', 'Plats principaux', '69.00', ['Poulet' => '170', 'Riz pilaf maison' => '190', 'Sauce tomate' => '70']],
            ['Bol de légumes', 'Plats principaux', '54.00', ['Riz pilaf maison' => '180', 'Sauce tomate' => '120', 'Courgettes' => '60', 'Amandes' => '12']],
            ['Tartine bolognaise', 'Entrées', '37.00', ['Pain burger' => '1', 'Sauce bolognaise' => '110', 'Parmesan' => '16']],
        ] as [$nom, $categorie, $prix, $ingredients]) {
            $categoriesPlats[$categorie] ??= $this->em->getRepository(CategoriePlat::class)->findOneBy(['nom' => $categorie]) ?? new CategoriePlat($categorie);
            $this->em->persist($categoriesPlats[$categorie]);
            $plat = new Plat($nom, $prix, $this->recette($articles, $ingredients));
            $plat->definirCategorie($categoriesPlats[$categorie]);
            $this->em->persist($plat);
            $plats[$nom] = $plat;
        }

        return $recettes;
    }

    private function recette(array $articles, array $ingredients, ?ArticleStock $produit = null, ?string $rendement = null): Recette
    {
        $recette = new Recette($produit, $rendement);
        foreach ($ingredients as $nom => $quantite) {
            $recette->ajouterComposant($articles[$nom], $quantite);
        }

        return $recette;
    }

    private function menus(array $plats): array
    {
        $menus = [];
        foreach ([
            ['Menu du marché', '85.00', ['Salade du marché', 'Bol de légumes']],
            ['Menu italien', '89.00', ['Pâtes à la sauce maison', 'Tartine bolognaise']],
            ['Menu déjeuner', '105.00', ['Verrine de tomates', 'Poulet au riz pilaf', 'Mousse au chocolat']],
        ] as [$nom, $prix, $composition]) {
            $menu = new Menu($nom, $prix, $plats[array_shift($composition)]);
            foreach ($composition as $plat) {
                $menu->ajouterPlat($plats[$plat]);
            }
            $this->em->persist($menu);
            $menus[] = $menu;
        }

        return $menus;
    }

    private function receptionner(array $articles, array $fournisseurs, \DateTimeImmutable $date, int $jour): void
    {
        $achats = [];
        foreach ($articles as $nom => $article) {
            if ($article->getType() !== TypeArticleStock::INGREDIENT
                || ($jour === 29 && in_array($nom, ['Cabillaud', 'Crevettes', 'Menthe'], true))) {
                continue;
            }
            [$fournisseur, $prix] = match ($nom) {
                'Bœuf haché' => [1, 89], 'Poulet' => [1, 48], 'Dinde' => [1, 72],
                'Cabillaud', 'Crevettes', 'Thon' => [2, 90],
                'Lait' => [4, 11], 'Crème' => [4, 38], 'Parmesan' => [4, 195],
                'Mozzarella', 'Beurre', 'Fromage frais' => [4, 78],
                'Farine', 'Sucre', 'Riz' => [3, 12], 'Pâtes sèches' => [3, 29],
                'Sel', 'Poivre', 'Cumin', 'Paprika', 'Vanille' => [3, 90],
                'Œufs', 'Citrons', 'Orange' => [0, 2], 'Pain burger' => [3, 4],
                'Huile d’olive', 'Vinaigre' => [5, 58], 'Tomates concassées' => [5, 20],
                default => [0, 22],
            };
            [$unite, $cible, $facteur] = match ($article->getUniteReference()) {
                UniteReference::PIECE => [UniteAchat::PIECE, 120, 1],
                UniteReference::ML => [UniteAchat::L, 15, 1000],
                UniteReference::G => in_array($nom, ['Ail', 'Basilic', 'Persil', 'Menthe', 'Aneth', 'Coriandre', 'Sel', 'Poivre', 'Cumin', 'Paprika', 'Vanille'], true)
                    ? [UniteAchat::G, 600, 1] : [UniteAchat::KG, 32, 1000],
            };
            $pas = 1000 * $facteur;
            $manque = $cible * $pas - $this->stock->enMilliUnites($article->getId());
            if ($manque < intdiv($cible * $pas, 6)) {
                continue;
            }
            $quantite = intdiv($manque + $pas - 1, $pas);
            $centimes = $quantite * $prix * (92 + ($jour * 3 + $fournisseur) % 17);
            if ($unite === UniteAchat::G) {
                $centimes = max(1, intdiv($centimes + 500, 1000));
            }
            $achats[$fournisseur] ??= new Achat($fournisseurs[$fournisseur], $date, StatutAchat::COMMANDE);
            $achats[$fournisseur]->ajouterLigne($article, (string) $quantite, $unite, sprintf('%d.%02d', intdiv($centimes, 100), $centimes % 100));
        }

        foreach ($achats as $achat) {
            $this->em->persist($achat);
        }
        $this->em->flush();
        foreach ($achats as $achat) {
            $this->reception->receptionner($achat->getId(), $date);
        }
    }

    private function produire(array $recettes, \DateTimeImmutable $date, int $jour): void
    {
        foreach ($recettes as [$recette, $rendement, $cible]) {
            $article = $recette->getArticleProduit();
            if ($jour === 29 && $article->getNom() === 'Vinaigrette aux herbes') {
                continue;
            }
            while ($this->stock->enMilliUnites($article->getId()) < $cible * 1000) {
                $reel = intdiv($rendement * (95 + $jour % 9), 100);
                $lot = new Fabrication($recette, $date, (string) $reel);
                $this->em->persist($lot);
                $this->em->flush();
                $this->fabrication->confirmer($lot->getId());
            }
        }
    }

    private function commander(array $plats, array $menus, array $selection, array $serveurs, callable $heure, int $jour): void
    {
        $commandes = [];
        for ($index = 0; $index < 11 + $jour % 5; ++$index) {
            $phase = $jour === 29 ? (['attente', 'brouillon', 'validee', 'preparation', 'prete'][$index] ?? 'servie') : 'servie';
            $offre = $selection[($jour * 7 + $index) % count($selection)];
            if ($jour === 29) {
                $offre = match ($phase) {
                    'attente' => $plats['Salade du marché'],
                    'preparation' => $menus[0],
                    'validee' => $plats['Bolognaise'],
                    default => $index % 2 === 0 ? $plats['Mousse au chocolat'] : $plats['Bolognaise'],
                };
            }
            $serveur = $serveurs[($jour + $index) % count($serveurs)];
            $commande = new Commande(10 + $index, $serveur, $heure(53 + $index));
            if ($offre instanceof Menu) {
                $commande->ajouterLigne($offre->getPrixMenu(), menu: $offre);
            } else {
                $commande->ajouterLigne($offre->getPrixCarte(), plat: $offre);
            }
            if ($phase === 'servie' && $index % 3 === 0) {
                $dessert = $plats['Mousse au chocolat'];
                $commande->ajouterLigne($dessert->getPrixCarte(), plat: $dessert);
            }
            $this->em->persist($commande);
            $commandes[] = [$commande, $serveur, $phase];
        }

        $this->em->flush();
        foreach ($commandes as [$commande, $serveur, $phase]) {
            if ($phase !== 'brouillon') {
                $this->salle->valider($commande->getId(), $serveur);
            }
            if ($phase === 'attente' && $commande->getLignes()[0]->getStatut() !== StatutLigneCommande::EN_ATTENTE_FABRICATION) {
                throw new \LogicException('La salade du marché doit attendre une fabrication de vinaigrette.');
            }
        }
        foreach ($commandes as [$commande, , $phase]) {
            if (!in_array($phase, ['preparation', 'prete', 'servie'], true)) {
                continue;
            }
            $ids = array_map(static fn ($ligne) => $ligne->getId(), $commande->getLignes());
            $this->service->commencerPreparation($ids);
            foreach ($commande->getLignes() as $ligne) {
                foreach ($ligne->getPlatsCommandes() as $index => $portion) {
                    if ($phase !== 'preparation' || $index === 0) {
                        $this->service->marquerPortionPrete($ligne->getId(), $portion->getId());
                    }
                }
            }
            if ($phase !== 'preparation') {
                $this->service->confirmerLignesCuisine($ids, $heure(76));
            }
        }
        foreach ($commandes as $index => [$commande, , $phase]) {
            if ($phase === 'servie') {
                foreach ($commande->getLignes() as $ligne) {
                    $this->service->servir($ligne->getId(), $heure(80 + intdiv($index * 12, 14)));
                }
            }
        }
    }

    private function compter(array $articles, \DateTimeImmutable $date, int $jour): void
    {
        $inventaire = new Inventaire($date, StatutInventaire::BROUILLON, match ($jour) {
            28 => 'Fin de service : comptage des produits frais',
            29 => 'Contrôle des ruptures et des réservations en cours',
            default => 'Comptage hebdomadaire de la réserve',
        });
        $cibles = match ($jour) {
            28 => ['Cabillaud' => [0, 'Bac vide'], 'Crevettes' => [0, 'Bac vide'], 'Vinaigrette aux herbes' => [0, 'Aucun reste utilisable']],
            29 => ['Menthe' => [50_000, 'Dernier bouquet entamé'], 'Bœuf haché' => [50_000, 'Écart après recomptage de la chambre froide']],
            default => ['Riz' => [null, 'Quantité conforme'], 'Lait' => [null, 'Écart au comptage des bouteilles'], 'Pommes de terre' => [null, 'Cagette retrouvée']],
        };
        if ($jour < 28) {
            $tomates = $articles['Tomates fraîches'];
            if ($this->stock->enMilliUnites($tomates->getId()) >= 250_000) {
                // La perte indépendante s’appuie sur les invariants de MouvementStock.
                $this->em->persist(new MouvementStock(
                    $tomates, $date, TypeMouvementStock::PERTE, '-250', $tomates->getCoutMoyenPondere(),
                    motifPerte: 'Tomates abîmées au tri de fin de service',
                ));
            }
        }
        foreach ($cibles as $nom => [$physique, $observation]) {
            $article = $articles[$nom];
            $solde = $this->stock->soldeEnMilliUnites($article->getId());
            $physique ??= match ($nom) {
                'Lait' => max(0, $solde - 150_000),
                'Pommes de terre' => $solde + 200_000,
                default => $solde,
            };
            $inventaire->ajouterLigne($article, $this->decimal($solde), $this->decimal($physique), $observation);
        }
        $this->em->persist($inventaire);
        $this->em->flush();
        $this->inventaire->valider($inventaire->getId(), $date);
    }

    private function decimal(int $quantite): string
    {
        return sprintf('%d.%03d', intdiv($quantite, 1000), $quantite % 1000);
    }
}
