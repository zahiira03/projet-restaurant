<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Achat;
use App\Entity\ArticleStock;
use App\Entity\CategorieIngredient;
use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\Fabrication;
use App\Entity\Fournisseur;
use App\Entity\Inventaire;
use App\Entity\Menu;
use App\Entity\MouvementStock;
use App\Entity\Plat;
use App\Entity\Recette;
use App\Entity\ReservationStock;
use App\Entity\Utilisateur;
use App\Enum\Allergene;
use App\Enum\RoleUtilisateur;
use App\Enum\StatutAllergenes;
use App\Enum\StatutAchat;
use App\Enum\StatutInventaire;
use App\Enum\StatutReservationStock;
use App\Enum\TypeArticleStock;
use App\Enum\TypeMouvementStock;
use App\Enum\UniteAchat;
use App\Enum\UniteReference;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

final class RestaurantFixtures extends Fixture
{
    private const INGREDIENTS = [
        'Pâtes sèches' => UniteReference::G,
        'Bœuf haché' => UniteReference::G,
        'Tomates concassées' => UniteReference::G,
        'Tomates fraîches' => UniteReference::G,
        'Oignons' => UniteReference::G,
        'Ail' => UniteReference::G,
        'Carottes' => UniteReference::G,
        'Céleri' => UniteReference::G,
        'Courgettes' => UniteReference::G,
        'Aubergines' => UniteReference::G,
        'Poivrons' => UniteReference::G,
        'Pommes de terre' => UniteReference::G,
        'Patates douces' => UniteReference::G,
        'Concombres' => UniteReference::G,
        'Laitue' => UniteReference::G,
        'Champignons' => UniteReference::G,
        'Épinards' => UniteReference::G,
        'Persil' => UniteReference::G,
        'Basilic' => UniteReference::G,
        'Coriandre' => UniteReference::G,
        'Menthe' => UniteReference::G,
        'Citrons' => UniteReference::PIECE,
        'Œufs' => UniteReference::PIECE,
        'Poulet' => UniteReference::G,
        'Dinde' => UniteReference::G,
        'Crevettes' => UniteReference::G,
        'Cabillaud' => UniteReference::G,
        'Thon' => UniteReference::G,
        'Pois chiches' => UniteReference::G,
        'Lentilles' => UniteReference::G,
        'Riz' => UniteReference::G,
        'Semoule' => UniteReference::G,
        'Farine' => UniteReference::G,
        'Chapelure' => UniteReference::G,
        'Pain burger' => UniteReference::PIECE,
        'Lait' => UniteReference::ML,
        'Crème' => UniteReference::ML,
        'Beurre' => UniteReference::G,
        'Parmesan' => UniteReference::G,
        'Mozzarella' => UniteReference::G,
        'Fromage frais' => UniteReference::G,
        'Huile d’olive' => UniteReference::ML,
        'Vinaigre' => UniteReference::ML,
        'Sel' => UniteReference::G,
        'Poivre' => UniteReference::G,
        'Cumin' => UniteReference::G,
        'Paprika' => UniteReference::G,
        'Sucre' => UniteReference::G,
        'Chocolat noir' => UniteReference::G,
        'Vanille' => UniteReference::G,
    ];

    /**
     * Produits emballés rattachés à une vraie fiche Open Food Facts (codes vérifiés le 4 décembre 2026).
     * Les allergènes sont lus par `app:allergenes:synchroniser`, jamais pendant le chargement des fixtures.
     */
    private const CODES_BARRES = [
        'Pâtes sèches' => '8076800195057',
        'Tomates concassées' => '8005110170300',
        'Lait' => '6111266962187',
        'Crème' => '3451790439506',
        'Parmesan' => '8010721001509',
        'Mozzarella' => '8000430138719',
        'Chocolat noir' => '3046920021043',
    ];

    /** Produits frais ou en vrac sans code-barres : allergènes déclarés par le gérant. */
    private const ALLERGENES_GERANT = [
        'Œufs' => [Allergene::OEUFS],
        'Crevettes' => [Allergene::CRUSTACES],
        'Cabillaud' => [Allergene::POISSON],
        'Thon' => [Allergene::POISSON],
        'Céleri' => [Allergene::CELERI],
        'Farine' => [Allergene::GLUTEN],
        'Chapelure' => [Allergene::GLUTEN],
        'Semoule' => [Allergene::GLUTEN],
        'Beurre' => [Allergene::LAIT],
        'Fromage frais' => [Allergene::LAIT],
    ];

    /** Produits transformés laissés sans information, pour montrer le cas « à vérifier ». */
    private const ALLERGENES_INCONNUS = ['Pain burger', 'Vinaigre'];

    private const PLATS = [
        ['Bolognaise', '55.00', [
            'Pâtes cuites' => '250',
            'Bœuf haché' => '100',
            'Tomates concassées' => '120',
        ]],
        ['Verrine de tomates', '25.00', [
            'Tomates concassées' => '120',
            'Fromage frais' => '35',
            'Basilic' => '3',
            'Huile d’olive' => '5',
        ]],
        ['Mousse au chocolat', '25.00', [
            'Chocolat noir' => '45',
            'Œufs' => '1',
            'Sucre' => '12',
            'Vanille' => '1',
        ]],
        ['Pâtes aux champignons', '60.00', [
            'Pâtes cuites' => '230',
            'Champignons' => '95',
            'Crème' => '55',
            'Parmesan' => '15',
            'Ail' => '3',
        ]],
        ['Poulet citron et riz', '64.00', [
            'Poulet' => '165',
            'Citrons' => '1',
            'Riz' => '75',
            'Huile d’olive' => '8',
            'Persil' => '4',
        ]],
        ['Dinde au paprika', '62.00', [
            'Dinde' => '150',
            'Paprika' => '3',
            'Patates douces' => '180',
            'Poivre' => '1',
            'Huile d’olive' => '8',
        ]],
        ['Cabillaud au four', '78.00', [
            'Cabillaud' => '150',
            'Pommes de terre' => '180',
            'Citrons' => '1',
            'Persil' => '4',
        ]],
        ['Crevettes sautées', '82.00', [
            'Crevettes' => '140',
            'Poivrons' => '70',
            'Ail' => '4',
            'Riz' => '75',
            'Coriandre' => '4',
        ]],
        ['Salade au thon', '49.00', [
            'Thon' => '90',
            'Laitue' => '65',
            'Concombres' => '60',
            'Tomates fraîches' => '75',
            'Vinaigre' => '7',
        ]],
        ['Salade de pois chiches', '39.00', [
            'Pois chiches' => '90',
            'Concombres' => '70',
            'Menthe' => '4',
            'Cumin' => '2',
            'Huile d’olive' => '8',
        ]],
        ['Soupe de lentilles', '34.00', [
            'Lentilles' => '65',
            'Carottes' => '45',
            'Oignons' => '30',
            'Céleri' => '20',
            'Cumin' => '2',
        ]],
        ['Couscous aux légumes', '54.00', [
            'Semoule' => '100',
            'Courgettes' => '70',
            'Carottes' => '65',
            'Pois chiches' => '35',
            'Coriandre' => '4',
        ]],
        ['Gratin d’aubergines', '52.00', [
            'Aubergines' => '170',
            'Tomates concassées' => '90',
            'Mozzarella' => '55',
            'Basilic' => '4',
        ]],
        ['Omelette aux épinards', '38.00', [
            'Œufs' => '2',
            'Épinards' => '60',
            'Beurre' => '8',
            'Sel' => '1',
            'Poivre' => '1',
        ]],
        ['Burger maison', '68.00', [
            'Pain burger' => '1',
            'Bœuf haché' => '130',
            'Laitue' => '25',
            'Tomates fraîches' => '35',
            'Oignons' => '20',
        ]],
        ['Poulet pané', '59.00', [
            'Poulet' => '150',
            'Chapelure' => '30',
            'Farine' => '20',
            'Œufs' => '1',
            'Paprika' => '2',
        ]],
        ['Velouté de courgettes', '33.00', [
            'Courgettes' => '170',
            'Pommes de terre' => '55',
            'Crème' => '30',
            'Ail' => '3',
        ]],
        ['Riz au lait vanillé', '27.00', [
            'Riz' => '45',
            'Lait' => '170',
            'Sucre' => '18',
            'Vanille' => '1',
        ]],
        ['Crêpe au chocolat', '30.00', [
            'Farine' => '55',
            'Lait' => '90',
            'Œufs' => '1',
            'Beurre' => '6',
            'Chocolat noir' => '30',
        ]],
        ['Ratatouille', '44.00', [
            'Aubergines' => '65',
            'Courgettes' => '70',
            'Poivrons' => '50',
            'Tomates fraîches' => '85',
            'Oignons' => '35',
            'Huile d’olive' => '9',
        ]],
    ];

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.environment%')] private readonly string $environnement,
        #[Autowire('%env(RESTAURANT_DEMO_PASSWORD)%')] private readonly string $motDePasseDemo,
        private readonly ?ActiviteRestaurant $activite = null,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        if ($this->activite !== null && !$this->activite->peutCharger()) {
            return;
        }
        $articles = $this->chargerArticles($manager);
        $plats = $this->chargerPlats($manager, $articles);
        $this->chargerCategories($manager, $articles, $plats);
        $menu = $this->chargerFormule($manager, $plats);
        $serveur = $this->chargerCommande($manager, $menu);
        $manager->flush();

        $this->chargerComptesDemo($manager, $serveur);
        $manager->flush();

        if ($this->activite === null) {
            // Jeu minimal utilisé par les tests existants qui instancient la fixture directement.
            $this->chargerStock($manager, $articles, $plats['Bolognaise'], $serveur);
            $manager->flush();
        } else {
            $this->activite->charger($articles, $plats, $menu, $serveur);
        }
    }

    /**
     * @param array<string, ArticleStock> $articles
     * @param array<string, Plat> $plats
     */
    private function chargerCategories(ObjectManager $manager, array $articles, array $plats): void
    {
        $categoriesPlats = [
            'Plats principaux' => ['Bolognaise', 'Pâtes aux champignons', 'Poulet citron et riz', 'Cabillaud au four', 'Burger maison'],
            'Entrées' => ['Verrine de tomates', 'Salade au thon', 'Salade de pois chiches'],
            'Desserts' => ['Mousse au chocolat', 'Riz au lait vanillé', 'Crêpe au chocolat'],
        ];
        $categoriesIngredients = [
            'Épicerie' => ['Farine', 'Pâtes sèches', 'Tomates concassées'],
            'Fruits et légumes' => ['Tomates fraîches'],
        ];
        foreach ($categoriesPlats as $nom => $membres) {
            $categorie = $manager->getRepository(CategoriePlat::class)->findOneBy(['nom' => $nom]) ?? new CategoriePlat($nom);
            $manager->persist($categorie);
            foreach ($membres as $membre) {
                if ($plats[$membre]->getCategorie() === null) {
                    $plats[$membre]->definirCategorie($categorie);
                }
            }
        }
        foreach ($categoriesIngredients as $nom => $membres) {
            $categorie = $manager->getRepository(CategorieIngredient::class)->findOneBy(['nom' => $nom]) ?? new CategorieIngredient($nom);
            $manager->persist($categorie);
            foreach ($membres as $membre) {
                if ($articles[$membre]->getCategorie() === null) {
                    $articles[$membre]->definirCategorie($categorie);
                }
            }
        }
    }

    private function chargerComptesDemo(ObjectManager $manager, Utilisateur $serveur): void
    {
        if (!in_array($this->environnement, ['dev', 'test'], true) || $this->motDePasseDemo === '') {
            return;
        }

        foreach ([
            ['serveur@restaurant.example', $serveur],
            ['cuisine@restaurant.example', new Utilisateur('Cuisine de démonstration', RoleUtilisateur::CUISINE)],
            ['gerant@restaurant.example', new Utilisateur('Gérant de démonstration', RoleUtilisateur::GERANT)],
        ] as [$email, $compte]) {
            if ($manager->getRepository(Utilisateur::class)->findOneBy(['email' => $email]) !== null || $compte->getUserIdentifier() !== '') {
                continue;
            }

            $compte->activerConnexion($email, $this->hasher->hashPassword($compte, $this->motDePasseDemo));
            $manager->persist($compte);
        }
    }

    private function renseignerAllergenes(ArticleStock $ingredient): void
    {
        $nom = $ingredient->getNom();
        if ($ingredient->getCodeBarre() !== null || $ingredient->getStatutAllergenes() !== StatutAllergenes::NON_RENSEIGNE) {
            return;
        }

        if (isset(self::CODES_BARRES[$nom])) {
            $ingredient->rattacherCodeBarre(self::CODES_BARRES[$nom]);
        } elseif (!in_array($nom, self::ALLERGENES_INCONNUS, true)) {
            $ingredient->validerAllergenesParGerant(self::ALLERGENES_GERANT[$nom] ?? [], new \DateTimeImmutable('yesterday 09:00'));
        }
    }

    /** @return array<string, ArticleStock> */
    private function chargerArticles(ObjectManager $manager): array
    {
        $articles = [];
        $repository = $manager->getRepository(ArticleStock::class);
        foreach (self::INGREDIENTS as $nom => $unite) {
            $articles[$nom] = $repository->findOneBy(['nom' => $nom, 'type' => TypeArticleStock::INGREDIENT])
                ?? new ArticleStock($nom, TypeArticleStock::INGREDIENT, $unite);
            $manager->persist($articles[$nom]);
            $this->renseignerAllergenes($articles[$nom]);
        }

        $patesCuites = $repository->findOneBy(['nom' => 'Pâtes cuites', 'type' => TypeArticleStock::PREPARATION])
            ?? new ArticleStock('Pâtes cuites', TypeArticleStock::PREPARATION, UniteReference::G);
        $manager->persist($patesCuites);
        $articles['Pâtes cuites'] = $patesCuites;

        if ($patesCuites->getId() === null || $manager->getRepository(Recette::class)->findOneBy(['articleProduit' => $patesCuites]) === null) {
            $fabrication = new Recette($patesCuites, '1100');
            $fabrication->ajouterComposant($articles['Pâtes sèches'], '500');
            $manager->persist($fabrication);
        }

        return $articles;
    }

    /**
     * @param array<string, ArticleStock> $articles
     * @return array<string, Plat>
     */
    private function chargerPlats(ObjectManager $manager, array $articles): array
    {
        $plats = [];
        $repository = $manager->getRepository(Plat::class);
        foreach (self::PLATS as [$nom, $prix, $composants]) {
            $plat = $repository->findOneBy(['nom' => $nom]);
            if ($plat === null) {
                $recette = new Recette();
                foreach ($composants as $article => $quantite) {
                    $recette->ajouterComposant($articles[$article], $quantite);
                }

                $plat = new Plat($nom, $prix, $recette);
                $manager->persist($plat);
            }

            $plats[$nom] = $plat;
        }

        return $plats;
    }

    /** @param array<string, Plat> $plats */
    private function chargerFormule(ObjectManager $manager, array $plats): Menu
    {
        $nom = 'Formule bolognaise de démonstration';
        $menu = $manager->getRepository(Menu::class)->findOneBy(['nom' => $nom]);
        if ($menu === null) {
            $menu = new Menu($nom, '95.00', $plats['Bolognaise']);
            $menu->ajouterPlat($plats['Verrine de tomates']);
            $manager->persist($menu);
        }

        $dessert = $plats['Mousse au chocolat'];
        foreach ($menu->getComposition() as $ligne) {
            if ($ligne->getPlat() === $dessert) {
                return $menu;
            }
        }

        $menu->ajouterPlat($dessert);

        return $menu;
    }

    private function chargerCommande(ObjectManager $manager, Menu $menu): Utilisateur
    {
        $serveur = $manager->getRepository(Utilisateur::class)->findOneBy([
            'nom' => 'Serveur de démonstration',
            'role' => RoleUtilisateur::SERVEUR,
        ]);

        if ($serveur !== null && $manager->getRepository(Commande::class)->findOneBy(['saisiePar' => $serveur, 'numeroTable' => 4]) !== null) {
            return $serveur;
        }

        $serveur ??= new Utilisateur('Serveur de démonstration', RoleUtilisateur::SERVEUR);
        $commande = new Commande(4, $serveur);
        $commande->ajouterLigne($menu->getPrixMenu(), menu: $menu);
        $manager->persist($serveur);
        $manager->persist($commande);

        return $serveur;
    }

    /** @param array<string, ArticleStock> $articles */
    private function chargerStock(ObjectManager $manager, array $articles, Plat $bolognaise, Utilisateur $serveur): void
    {
        $dateComptage = new \DateTimeImmutable('yesterday 16:00');
        if ($manager->getRepository(Inventaire::class)->findOneBy(['dateComptage' => $dateComptage]) !== null) {
            return;
        }

        $this->chargerAchats($manager, $articles);
        $fabricationDate = new \DateTimeImmutable('yesterday 11:00');
        $recette = $manager->getRepository(Recette::class)->findOneBy(['articleProduit' => $articles['Pâtes cuites']]);
        if ($recette === null) {
            throw new \LogicException('La recette des pâtes cuites doit être chargée avant le stock de démonstration.');
        }

        $fabrication = new Fabrication($recette, $fabricationDate, '1100');
        $manager->persist($fabrication);
        $manager->persist(new MouvementStock(
            $articles['Pâtes sèches'], $fabricationDate, TypeMouvementStock::CONSOMMATION_FABRICATION,
            '-500', '0.030000', fabrication: $fabrication,
        ));
        $manager->persist(new MouvementStock(
            $articles['Pâtes cuites'], $fabricationDate, TypeMouvementStock::PRODUCTION_FABRICATION,
            '1100', '0.013636', fabrication: $fabrication,
        ));

        $inventaire = new Inventaire($dateComptage, StatutInventaire::VALIDE);
        $farine = $articles['Farine'];
        $ligneFarine = $inventaire->ajouterLigne($farine, '5000', '4900');
        $inventaire->ajouterLigne($articles['Pâtes cuites'], '1100', '1100');
        $manager->persist($inventaire);
        $manager->persist(new MouvementStock(
            $farine, $dateComptage, TypeMouvementStock::AJUSTEMENT_INVENTAIRE,
            '-100', '0.012000', ligneInventaire: $ligneFarine,
        ));

        $commande = new Commande(5, $serveur);
        $ligne = $commande->ajouterLigne($bolognaise->getPrixCarte(), plat: $bolognaise);
        $portion = $ligne->ajouterPortion($bolognaise, $bolognaise->getPrixCarte());
        foreach ($bolognaise->getRecette()->getLignes() as $composant) {
            $manager->persist(new ReservationStock(
                $portion, $composant->getArticleConsomme(), $composant->getQuantite(), StatutReservationStock::ACTIVE,
            ));
        }

        $ligne->marquerValidee();
        $commande->marquerValidee();
        $manager->persist($commande);
    }

    /** @param array<string, ArticleStock> $articles */
    private function chargerAchats(ObjectManager $manager, array $articles): void
    {
        $dateAchat = new \DateTimeImmutable('2 days ago 15:00');
        $dateReception = new \DateTimeImmutable('yesterday 08:00');
        $achats = [
            ['Épicerie des Dunes', 'contact@epicerie-des-dunes.example', [
                ['Farine', '5', UniteAchat::KG, '60.00', '5000', '0.012000'],
                ['Pâtes sèches', '2', UniteAchat::KG, '60.00', '2000', '0.030000'],
            ]],
            ['Boucherie du Cap', 'contact@boucherie-du-cap.example', [
                ['Bœuf haché', '2', UniteAchat::KG, '170.00', '2000', '0.085000'],
            ]],
            ['Conserverie des Jardins', 'contact@conserverie-des-jardins.example', [
                ['Tomates concassées', '3', UniteAchat::KG, '48.00', '3000', '0.016000'],
                ['Huile d’olive', '2', UniteAchat::L, '110.00', '2000', '0.055000'],
            ]],
            ['Ferme des Amandiers', 'contact@ferme-des-amandiers.example', [
                ['Œufs', '30', UniteAchat::PIECE, '45.00', '30', '1.500000'],
            ]],
        ];

        foreach ($achats as [$nom, $contact, $lignes]) {
            $fournisseur = new Fournisseur($nom, $contact);
            $achat = new Achat($fournisseur, $dateAchat, StatutAchat::RECEPTIONNE, $dateReception);
            $manager->persist($fournisseur);
            $manager->persist($achat);

            foreach ($lignes as [$nomArticle, $quantite, $unite, $montant, $quantiteReference, $coutUnitaire]) {
                $article = $articles[$nomArticle];
                $ligne = $achat->ajouterLigne($article, $quantite, $unite, $montant);
                $manager->persist(new MouvementStock(
                    $article, $dateReception, TypeMouvementStock::ENTREE_ACHAT, $quantiteReference, $coutUnitaire, ligneAchat: $ligne,
                ));
            }
        }
    }
}
