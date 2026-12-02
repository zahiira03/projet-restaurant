<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Fournisseur;
use App\Entity\Achat;
use App\Entity\ArticleStock;
use App\Entity\Commande;
use App\Entity\Fabrication;
use App\Entity\Inventaire;
use App\Entity\LigneCommande;
use App\Entity\Menu;
use App\Entity\MouvementStock;
use App\Entity\Plat;
use App\Entity\Recette;
use App\Entity\ReservationStock;
use App\Entity\Utilisateur;
use App\Enum\UniteAchat;
use App\Enum\StatutAchat;
use App\Enum\RoleUtilisateur;
use App\Enum\StatutInventaire;
use App\Enum\StatutReservationStock;
use App\Enum\TypeArticleStock;
use App\Enum\TypeMouvementStock;
use App\Enum\UniteReference;
use App\Service\ReceptionAchat;
use App\Service\ConfirmationFabrication;
use App\Service\DisponibiliteStock;
use App\Service\ServiceLigneCommande;
use App\Service\ValidationLigneCommande;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ValidationLigneCommandeTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $db;
    private ValidationLigneCommande $validation;
    private DisponibiliteStock $stock;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $this->em->getConnection();
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('SELECT DATABASE()'));
        self::assertStringStartsWith('8.', (string) $this->db->fetchOne('SELECT VERSION()'));
        $this->validation = self::getContainer()->get(ValidationLigneCommande::class);
        $this->stock = self::getContainer()->get(DisponibiliteStock::class);
        $this->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        parent::tearDown();
    }

    public function testStockSuffisantEtSecondeValidationSansDoublon(): void
    {
        $pates = $this->article('Pâtes cuites', '600', TypeArticleStock::PREPARATION);
        $plat = $this->plat('Bolognaise', '55.00', [[$pates, '200'], [$pates, '50']]);
        $commande = $this->commande();
        $ligne = $commande->ajouterLigne('55.00', plat: $plat);
        $this->em->flush();

        self::assertSame(600000, $this->stock->enMilliUnites($pates->getId()));
        self::assertTrue($this->validation->valider($ligne->getId()));
        self::assertFalse($this->validation->valider($ligne->getId()));
        self::assertSame('VALIDEE', $this->statut($ligne));
        self::assertSame('VALIDEE', $this->db->fetchOne('SELECT statut FROM commande WHERE id = ?', [$commande->getId()]));
        self::assertSame(1, $this->portions($ligne));
        self::assertSame([['article_id' => $pates->getId(), 'quantite_reservee' => '250.000', 'statut' => 'ACTIVE']], $this->reservations($ligne));
        self::assertSame('600.000', $this->db->fetchOne('SELECT SUM(variation_quantite) FROM mouvement_stock WHERE article_id = ?', [$pates->getId()]));
        self::assertSame(350000, $this->stock->enMilliUnites($pates->getId()));
    }

    public function testManqueDUnComposantDansLaFormuleNeReserveRien(): void
    {
        $pates = $this->article('Pâtes', '500');
        $sauce = $this->article('Sauce', '220');
        $bolognaise = $this->plat('Bolognaise', '55.00', [[$pates, '250'], [$sauce, '100']]);
        $verrine = $this->plat('Verrine', '25.00', [[$sauce, '25']]);
        $menu = new Menu('Formule', '70.00', $bolognaise, 2);
        $menu->ajouterPlat($verrine);
        $this->em->persist($menu);
        $commande = $this->commande();
        $ligne = $commande->ajouterLigne('70.00', menu: $menu);
        $this->em->flush();

        $this->assertRefusSansReservation($ligne, 'Sauce');
        self::assertSame(500000, $this->stock->enMilliUnites($pates->getId()));
        self::assertSame(220000, $this->stock->enMilliUnites($sauce->getId()));
    }

    public function testSeulesLesReservationsActivesReduisentLeDisponible(): void
    {
        $article = $this->article('Pâtes', '400');
        $plat = $this->plat('Bolognaise', '55.00', [[$article, '250']]);
        $ancienneLigne = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $anciennePortion = $ancienneLigne->ajouterPortion($plat, '55.00');
        $this->em->persist(new ReservationStock($anciennePortion, $article, '300', StatutReservationStock::LIBEREE));
        $premiere = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $seconde = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $this->em->flush();

        self::assertSame(400000, $this->stock->enMilliUnites($article->getId()));
        self::assertTrue($this->validation->valider($premiere->getId()));
        self::assertSame(150000, $this->stock->enMilliUnites($article->getId()));
        $this->assertRefusSansReservation($seconde, 'Pâtes');
        self::assertCount(1, $this->reservations($premiere));
    }

    public function testFormuleReserveChaquePortionEtRepartitLesCentimesDansLOrdre(): void
    {
        $article = $this->article('Tomates', '100');
        $verrine = $this->plat('Verrine', '25.00', [[$article, '10']]);
        $bolognaise = $this->plat('Bolognaise', '55.00', [[$article, '20']]);
        $menu = new Menu('Formule', '95.02', $verrine, 2);
        $menu->ajouterPlat($bolognaise);
        $this->em->persist($menu);
        $ligne = $this->commande()->ajouterLigne('95.02', menu: $menu);
        $this->em->flush();

        self::assertTrue($this->validation->valider($ligne->getId()));
        self::assertSame(['22.63', '22.62', '49.77'], $this->db->fetchFirstColumn(
            'SELECT part_prix_facture FROM plat_commande WHERE ligne_commande_id = ? ORDER BY id', [$ligne->getId()],
        ));
        self::assertCount(3, $this->reservations($ligne));
        self::assertSame(60000, $this->stock->enMilliUnites($article->getId()));
    }

    public function testFormuleSansPrixDeReferenceRepartitApartsEgales(): void
    {
        $article = $this->article('Sel', '1');
        $plat = $this->plat('Portion', '0.00', [[$article, '0.001']]);
        $menu = new Menu('Formule', '0.05', $plat, 3);
        $this->em->persist($menu);
        $ligne = $this->commande()->ajouterLigne('0.05', menu: $menu);
        $this->em->flush();

        self::assertTrue($this->validation->valider($ligne->getId()));
        self::assertSame(['0.02', '0.02', '0.01'], $this->db->fetchFirstColumn(
            'SELECT part_prix_facture FROM plat_commande WHERE ligne_commande_id = ? ORDER BY id', [$ligne->getId()],
        ));
        self::assertSame(997, $this->stock->enMilliUnites($article->getId()));
    }

    public function testFabricationSuffisanteReserveLaLigneSansDoubleMouvement(): void
    {
        [$ligne, $ancienne, $pates, $fabrication] = $this->preparerScenarioFabrication('300');
        $service = self::getContainer()->get(ConfirmationFabrication::class);

        self::assertTrue($service->confirmer($fabrication->getId()));
        self::assertFalse($service->confirmer($fabrication->getId()));
        self::assertSame('VALIDEE', $this->statut($ligne));
        self::assertSame(1, $this->portions($ligne));
        self::assertSame('250.000', $this->reservations($ligne)[0]['quantite_reservee']);
        self::assertSame('250.000', $this->reservations($ancienne)[0]['quantite_reservee']);
        self::assertSame(0, $this->stock->enMilliUnites($pates->getId()));
        self::assertSame('0.028000', $this->db->fetchOne('SELECT cout_moyen_pondere FROM article_stock WHERE id = ?', [$pates->getId()]));
        self::assertSame([
            ['variation_quantite' => '-500.000', 'cout_unitaire' => '0.020000'],
            ['variation_quantite' => '300.000', 'cout_unitaire' => '0.033333'],
        ], $this->mouvementsFabrication($fabrication));
    }

    public function testFabricationInsuffisantePreserveLesReservationsExistantes(): void
    {
        [$ligne, $ancienne, $pates, $fabrication] = $this->preparerScenarioFabrication('200');
        $service = self::getContainer()->get(ConfirmationFabrication::class);

        self::assertTrue($service->confirmer($fabrication->getId()));
        self::assertSame('EN_ATTENTE_FABRICATION', $this->statut($ligne));
        self::assertSame(0, $this->portions($ligne));
        self::assertSame([], $this->reservations($ligne));
        self::assertSame('ACTIVE', $this->reservations($ancienne)[0]['statut']);
        self::assertSame(150000, $this->stock->enMilliUnites($pates->getId()));
        self::assertSame('0.050000', $this->mouvementsFabrication($fabrication)[1]['cout_unitaire']);
    }

    public function testComposantsInsuffisantsLaissentLaLigneEnBrouillon(): void
    {
        $pates = $this->article('Pâtes cuites', '200', TypeArticleStock::PREPARATION);
        $patesSeches = $this->article('Pâtes sèches', '499');
        $recette = new Recette($pates, '300');
        $recette->ajouterComposant($patesSeches, '500');
        $this->em->persist($recette);
        $plat = $this->plat('Bolognaise', '55.00', [[$pates, '250']]);
        $ligne = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $this->em->flush();

        $this->assertRefusSansReservation($ligne, 'fabrication');
    }

    public function testConfirmationAnnuleLesMouvementsSiUnComposantManque(): void
    {
        $produit = $this->article('Préparation', '200', TypeArticleStock::PREPARATION);
        $produit->actualiserCoutMoyenPondere('0.020000');
        $disponible = $this->article('Composant disponible', '500');
        $disponible->actualiserCoutMoyenPondere('0.020000');
        $insuffisant = $this->article('Composant insuffisant', '49');
        $recette = new Recette($produit, '300');
        $recette->ajouterComposant($disponible, '500');
        $recette->ajouterComposant($insuffisant, '50');
        $this->em->persist($recette);
        $fabrication = new Fabrication($recette, new \DateTimeImmutable(), '300');
        $this->em->persist($fabrication);
        $this->em->flush();

        try {
            self::getContainer()->get(ConfirmationFabrication::class)->confirmer($fabrication->getId());
            self::fail('La fabrication aurait dû être refusée.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('Composant insuffisant', $exception->getMessage());
        }

        self::assertSame([], $this->mouvementsFabrication($fabrication));
        self::assertSame(500000, $this->stock->enMilliUnites($disponible->getId()));
        self::assertSame(200000, $this->stock->enMilliUnites($produit->getId()));
        self::assertSame('0.020000', $this->db->fetchOne('SELECT cout_moyen_pondere FROM article_stock WHERE id = ?', [$produit->getId()]));
    }

    /** @return array{LigneCommande, LigneCommande, ArticleStock, Fabrication} */
    private function preparerScenarioFabrication(string $rendement): array
    {
        $pates = $this->article('Pâtes cuites', '200', TypeArticleStock::PREPARATION);
        $pates->actualiserCoutMoyenPondere('0.020000');
        $patesSeches = $this->article('Pâtes sèches', '500');
        $patesSeches->actualiserCoutMoyenPondere('0.020000');
        $recette = new Recette($pates, '300');
        $recette->ajouterComposant($patesSeches, '500');
        $this->em->persist($recette);
        $plat = $this->plat('Bolognaise', '55.00', [[$pates, '250']]);
        $ancienne = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $portion = $ancienne->ajouterPortion($plat, '55.00');
        $ancienne->marquerValidee();
        $this->em->persist(new ReservationStock($portion, $pates, '250', StatutReservationStock::ACTIVE));
        $ligne = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $fabrication = new Fabrication($recette, new \DateTimeImmutable(), $rendement);
        $this->em->persist($fabrication);
        $this->em->flush();

        self::assertSame(-50000, $this->stock->enMilliUnites($pates->getId()));
        self::assertFalse($this->validation->valider($ligne->getId()));
        self::assertSame('EN_ATTENTE_FABRICATION', $this->statut($ligne));
        self::assertSame(0, $this->portions($ligne));
        self::assertSame([], $this->reservations($ligne));

        return [$ligne, $ancienne, $pates, $fabrication];
    }

    private function mouvementsFabrication(Fabrication $fabrication): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT variation_quantite, cout_unitaire FROM mouvement_stock WHERE fabrication_id = ? ORDER BY id',
            [$fabrication->getId()],
        );
    }

    public function testServicePlatUtiliseLaReservationEtFigeLeCout(): void
    {
        $article = $this->article('Pâtes', '600');
        $article->actualiserCoutMoyenPondere('0.020000');
        $plat = $this->plat('Bolognaise', '55.00', [[$article, '250']]);
        $ligne = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $this->em->flush();
        self::assertTrue($this->validation->valider($ligne->getId()));
        $plat->getRecette()->getLignes()[0]->modifierQuantite('500');
        $article->actualiserCoutMoyenPondere('0.030000');
        $this->em->flush();

        $service = $this->confirmerCuisine($ligne);
        self::assertTrue($service->servir($ligne->getId()));
        $date = $this->db->fetchOne('SELECT date_service FROM ligne_commande WHERE id = ?', [$ligne->getId()]);
        self::assertNotNull($date);
        self::assertSame('SERVIE', $this->statut($ligne));
        self::assertSame('SERVIE', $this->db->fetchOne('SELECT statut FROM commande WHERE id = ?', [$ligne->getCommande()->getId()]));
        self::assertSame(['CONSOMMEE'], array_column($this->reservations($ligne), 'statut'));
        self::assertSame([['variation_quantite' => '-250.000', 'cout_unitaire' => '0.030000']], $this->sortiesService($ligne));
        self::assertSame(350000, $this->stock->enMilliUnites($article->getId()));

        $article->actualiserCoutMoyenPondere('0.080000');
        $this->em->flush();
        self::assertFalse($service->servir($ligne->getId()));
        self::assertCount(1, $this->sortiesService($ligne));
        self::assertSame($date, $this->db->fetchOne('SELECT date_service FROM ligne_commande WHERE id = ?', [$ligne->getId()]));
        self::assertSame([['statut_cuisine' => 'SERVIE', 'cout_matiere_au_service' => '7.500000']], $this->etatsPortions($ligne));
    }

    public function testServiceFormuleSertToutesLesPortionsEnUneAction(): void
    {
        [$ligne, $article] = $this->preparerFormulePourService();
        $service = $this->confirmerCuisine($ligne);
        self::assertTrue($service->servir($ligne->getId()));
        self::assertSame([
            ['statut_cuisine' => 'SERVIE', 'cout_matiere_au_service' => '5.000000'],
            ['statut_cuisine' => 'SERVIE', 'cout_matiere_au_service' => '7.500000'],
        ], $this->etatsPortions($ligne));
        self::assertSame(['CONSOMMEE', 'CONSOMMEE', 'CONSOMMEE'], array_column($this->reservations($ligne), 'statut'));
        self::assertCount(3, $this->sortiesService($ligne));
        self::assertSame(0, $this->stock->soldeEnMilliUnites($article->getId()));
    }

    public function testServiceRefuseSansConfirmationCuisine(): void
    {
        [$ligne] = $this->preparerFormulePourService();
        $service = self::getContainer()->get(ServiceLigneCommande::class);
        $portion = $ligne->getPlatsCommandes()[0];
        $service->marquerPortionPrete($ligne->getId(), $portion->getId());

        try {
            $service->confirmerCuisine($ligne->getId());
            self::fail('La cuisine ne doit pas confirmer une formule incomplète.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('Toutes les portions', $exception->getMessage());
        }

        self::assertNull($this->db->fetchOne('SELECT date_confirmation_cuisine FROM ligne_commande WHERE id = ?', [$ligne->getId()]));
        self::assertSame([], $this->sortiesService($ligne));
    }

    public function testServiceRefuseLeManqueDeStockSansModificationPartielle(): void
    {
        [$ligne, $article, $sauce] = $this->preparerFormulePourService();
        $service = $this->confirmerCuisine($ligne);
        $inventaire = new Inventaire(new \DateTimeImmutable(), StatutInventaire::VALIDE);
        $ligneInventaire = $inventaire->ajouterLigne($sauce, '100', '24');
        $this->em->persist($inventaire);
        $this->em->persist(new MouvementStock($sauce, new \DateTimeImmutable(), TypeMouvementStock::AJUSTEMENT_INVENTAIRE, '-76', ligneInventaire: $ligneInventaire));
        $this->em->flush();

        try {
            $service->servir($ligne->getId());
            self::fail('La formule ne doit pas être servie avec une sauce insuffisante.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('Sauce', $exception->getMessage());
        }

        self::assertSame([], $this->sortiesService($ligne));
        self::assertSame('VALIDEE', $this->statut($ligne));
        self::assertNull($this->db->fetchOne('SELECT date_service FROM ligne_commande WHERE id = ?', [$ligne->getId()]));
        self::assertSame(['ACTIVE', 'ACTIVE', 'ACTIVE'], array_column($this->reservations($ligne), 'statut'));
        self::assertSame([
            ['statut_cuisine' => 'PRETE', 'cout_matiere_au_service' => null],
            ['statut_cuisine' => 'PRETE', 'cout_matiere_au_service' => null],
        ], $this->etatsPortions($ligne));
        self::assertSame(500000, $this->stock->soldeEnMilliUnites($article->getId()));
        self::assertSame(24000, $this->stock->soldeEnMilliUnites($sauce->getId()));
    }

    public function testServiceProtegeLaPremiereReservationApresInventaire(): void
    {
        $article = $this->article('Pâtes', '500');
        $article->actualiserCoutMoyenPondere('0.020000');
        $plat = $this->plat('Bolognaise', '55.00', [[$article, '250']]);
        $premiere = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $seconde = $this->commande()->ajouterLigne('55.00', plat: $plat);
        $this->em->flush();

        self::assertTrue($this->validation->valider($premiere->getId()));
        self::assertTrue($this->validation->valider($seconde->getId()));
        $service = $this->confirmerCuisine($premiere);
        $this->confirmerCuisine($seconde);
        $date = new \DateTimeImmutable();
        $inventaire = new Inventaire($date, StatutInventaire::VALIDE);
        $ligneInventaire = $inventaire->ajouterLigne($article, '500', '300');
        $this->em->persist($inventaire);
        $this->em->persist(new MouvementStock(
            $article, $date, TypeMouvementStock::AJUSTEMENT_INVENTAIRE, '-200', ligneInventaire: $ligneInventaire,
        ));
        $this->em->flush();
        self::assertSame(300000, $this->stock->soldeEnMilliUnites($article->getId()));

        try {
            $secondeServie = $service->servir($seconde->getId());
        } catch (\DomainException $exception) {
            self::assertStringContainsString('priorité', $exception->getMessage());
            $secondeServie = false;
        }

        self::assertFalse($secondeServie, 'La seconde ligne ne doit pas prendre le stock de la première.');
        self::assertSame([], $this->sortiesService($seconde));
        self::assertSame('VALIDEE', $this->statut($seconde));
        self::assertSame([['statut_cuisine' => 'PRETE', 'cout_matiere_au_service' => null]], $this->etatsPortions($seconde));
        self::assertSame(['ACTIVE'], array_column($this->reservations($seconde), 'statut'));
        self::assertNull($this->db->fetchOne('SELECT date_service FROM ligne_commande WHERE id = ?', [$seconde->getId()]));
        self::assertSame(300000, $this->stock->soldeEnMilliUnites($article->getId()));

        // Doctrine ferme le gestionnaire après le refus transactionnel.
        self::getContainer()->get(\Doctrine\Persistence\ManagerRegistry::class)->resetManager();
        $this->em = self::getContainer()->get(\Doctrine\Persistence\ManagerRegistry::class)->getManager();
        $service = new ServiceLigneCommande($this->em, $this->stock);
        self::assertTrue($service->servir($premiere->getId()));
        self::assertSame('SERVIE', $this->statut($premiere));
        self::assertCount(1, $this->sortiesService($premiere));
        self::assertSame(50000, $this->stock->soldeEnMilliUnites($article->getId()));
        $articleRecharge = $this->em->find(ArticleStock::class, $article->getId());
        $fournisseur = new Fournisseur('Fournisseur test', 'stock@example.test');
        $achat = new Achat($fournisseur, $date, StatutAchat::BROUILLON);
        $achat->ajouterLigne($articleRecharge, '200', UniteAchat::G, '4.00');
        $this->em->persist($fournisseur);
        $this->em->persist($achat);
        $this->em->flush();
        (new ReceptionAchat($this->em))->receptionner($achat->getId());
        self::assertSame(250000, $this->stock->soldeEnMilliUnites($article->getId()));
        self::assertTrue($service->servir($seconde->getId()));
        self::assertSame('SERVIE', $this->statut($seconde));
        self::assertSame(['CONSOMMEE'], array_column($this->reservations($seconde), 'statut'));
        self::assertCount(1, $this->sortiesService($seconde));
        self::assertSame(0, $this->stock->soldeEnMilliUnites($article->getId()));
    }

    private function confirmerCuisine(LigneCommande $ligne): ServiceLigneCommande
    {
        $service = self::getContainer()->get(ServiceLigneCommande::class);
        foreach ($ligne->getPlatsCommandes() as $portion) {
            $service->marquerPortionPrete($ligne->getId(), $portion->getId());
        }
        $service->confirmerCuisine($ligne->getId());

        return $service;
    }

    private function preparerFormulePourService(): array
    {
        $article = $this->article('Pâtes', '500');
        $article->actualiserCoutMoyenPondere('0.020000');
        $sauce = $this->article('Sauce', '100', cout: '0.100000');
        $plat = $this->plat('Bolognaise', '55.00', [[$article, '250']]);
        $verrine = $this->plat('Verrine', '25.00', [[$sauce, '25'], [$article, '250']]);
        $menu = new Menu('Formule', '70.00', $plat);
        $menu->ajouterPlat($verrine);
        $this->em->persist($menu);
        $ligne = $this->commande()->ajouterLigne('70.00', menu: $menu);
        $this->em->flush();
        self::assertTrue($this->validation->valider($ligne->getId()));

        return [$ligne, $article, $sauce];
    }

    private function sortiesService(LigneCommande $ligne): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT m.variation_quantite, m.cout_unitaire FROM mouvement_stock m
             JOIN reservation_stock r ON r.id = m.reservation_stock_id
             JOIN plat_commande p ON p.id = r.plat_commande_id
             WHERE p.ligne_commande_id = ? AND m.type = ? ORDER BY m.id',
            [$ligne->getId(), TypeMouvementStock::SORTIE_SERVICE->value],
        );
    }

    private function etatsPortions(LigneCommande $ligne): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT statut_cuisine, cout_matiere_au_service FROM plat_commande WHERE ligne_commande_id = ? ORDER BY id',
            [$ligne->getId()],
        );
    }

    private function article(string $nom, string $quantite, TypeArticleStock $type = TypeArticleStock::INGREDIENT, ?string $cout = null): ArticleStock
    {
        $article = new ArticleStock($nom, $type, UniteReference::G);
        $date = new \DateTimeImmutable();
        $inventaire = new Inventaire($date, StatutInventaire::VALIDE);
        $ligne = $inventaire->ajouterLigne($article, '0', $quantite);
        $this->em->persist($article);
        $this->em->persist($inventaire);
        $this->em->persist(new MouvementStock(
            $article, $date, TypeMouvementStock::AJUSTEMENT_INVENTAIRE, $quantite, $cout, ligneInventaire: $ligne,
        ));

        return $article;
    }

    private function plat(string $nom, string $prix, array $composants): Plat
    {
        $recette = new Recette();
        foreach ($composants as [$article, $quantite]) {
            $recette->ajouterComposant($article, $quantite);
        }
        $plat = new Plat($nom, $prix, $recette);
        $this->em->persist($plat);

        return $plat;
    }

    private function commande(): Commande
    {
        $serveur = new Utilisateur('Serveur test', RoleUtilisateur::SERVEUR);
        $commande = new Commande(91, $serveur);
        $this->em->persist($serveur);
        $this->em->persist($commande);

        return $commande;
    }

    private function assertRefusSansReservation(LigneCommande $ligne, string $article): void
    {
        try {
            $this->validation->valider($ligne->getId());
            self::fail('La ligne aurait dû rester en brouillon.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString($article, $exception->getMessage());
        }
        self::assertSame('BROUILLON', $this->statut($ligne));
        self::assertSame(0, $this->portions($ligne));
        self::assertSame([], $this->reservations($ligne));
    }

    private function statut(LigneCommande $ligne): string
    {
        return $this->db->fetchOne('SELECT statut FROM ligne_commande WHERE id = ?', [$ligne->getId()]);
    }

    private function portions(LigneCommande $ligne): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM plat_commande WHERE ligne_commande_id = ?', [$ligne->getId()]);
    }

    private function reservations(LigneCommande $ligne): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT r.article_id, r.quantite_reservee, r.statut FROM reservation_stock r
             JOIN plat_commande p ON p.id = r.plat_commande_id WHERE p.ligne_commande_id = ? ORDER BY r.id',
            [$ligne->getId()],
        );
    }
}
