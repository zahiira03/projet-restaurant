<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ArticleStock;
use App\Entity\Commande;
use App\Entity\Inventaire;
use App\Entity\MouvementStock;
use App\Entity\Plat;
use App\Entity\Recette;
use App\Entity\ReservationStock;
use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Enum\StatutInventaire;
use App\Enum\StatutReservationStock;
use App\Enum\TypeArticleStock;
use App\Enum\TypeMouvementStock;
use App\Enum\UniteReference;
use App\Service\DisponibiliteStock;
use App\Service\ValidationInventaire;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ValidationInventaireTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $db;
    private DisponibiliteStock $stock;
    private ValidationInventaire $validation;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $this->em->getConnection();
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('SELECT DATABASE()'));
        self::assertStringStartsWith('8.', (string) $this->db->fetchOne('SELECT VERSION()'));
        $this->stock = self::getContainer()->get(DisponibiliteStock::class);
        $this->validation = self::getContainer()->get(ValidationInventaire::class);
        $this->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        parent::tearDown();
    }

    public function testEcartsPositifNegatifEtNulAppliquesUneSeuleFoisAuSoldeCourant(): void
    {
        $date = new \DateTimeImmutable('-1 day');
        $farine = $this->article('Farine', '5000', $date);
        $sucre = $this->article('Sucre', '500', $date);
        $sel = $this->article('Sel', '300', $date);

        $inventaire = new Inventaire($date, StatutInventaire::BROUILLON);
        $ligneFarine = $inventaire->ajouterLigne($farine, '5000', '4900');
        $ligneSucre = $inventaire->ajouterLigne($sucre, '500', '501.125');
        $ligneSel = $inventaire->ajouterLigne($sel, '300', '300');
        $this->em->persist($inventaire);

        // Une entrée après le comptage ajoute 200 g au solde de farine.
        $this->ajouterMouvement($farine, '200', $date->modify('+1 hour'));
        $this->em->flush();
        self::assertTrue($this->validation->valider($inventaire->getId()));
        self::assertFalse($this->validation->valider($inventaire->getId()));

        self::assertSame('VALIDE', $this->db->fetchOne('SELECT statut FROM inventaire WHERE id = ?', [$inventaire->getId()]));
        self::assertSame(['-100.000'], $this->variations($ligneFarine->getId()));
        self::assertSame(['1.125'], $this->variations($ligneSucre->getId()));
        self::assertSame([], $this->variations($ligneSel->getId()));
        self::assertSame(5_100_000, $this->stock->soldeEnMilliUnites($farine->getId()));
        self::assertSame(501_125, $this->stock->soldeEnMilliUnites($sucre->getId()));
        self::assertSame(300_000, $this->stock->soldeEnMilliUnites($sel->getId()));
    }

    public function testInventairePeutRendreLeDisponibleNegatifSansLibererLesReservations(): void
    {
        $date = new \DateTimeImmutable();
        $article = $this->article('Pâtes cuites', '500', $date);
        $serveur = new Utilisateur('Serveur test', RoleUtilisateur::SERVEUR);
        $commande = new Commande(91, $serveur);
        $recette = new Recette();
        $recette->ajouterComposant($article, '250');
        $plat = new Plat('Bolognaise', '55.00', $recette);
        $ligne = $commande->ajouterLigne('55.00', plat: $plat);
        $portion = $ligne->ajouterPortion($plat, '55.00');
        $reservation = new ReservationStock($portion, $article, '250', StatutReservationStock::ACTIVE);
        $ligne->marquerValidee();
        $commande->marquerValidee();
        foreach ([$serveur, $plat, $commande, $reservation] as $entite) {
            $this->em->persist($entite);
        }

        $inventaire = new Inventaire($date, StatutInventaire::BROUILLON);
        $inventaire->ajouterLigne($article, '500', '200');
        $this->em->persist($inventaire);
        $this->em->flush();

        self::assertTrue($this->validation->valider($inventaire->getId()));
        self::assertSame(200_000, $this->stock->soldeEnMilliUnites($article->getId()));
        self::assertSame(-50_000, $this->stock->enMilliUnites($article->getId()));
        self::assertSame(['statut' => 'ACTIVE', 'quantite_reservee' => '250.000'], $this->db->fetchAssociative(
            'SELECT statut, quantite_reservee FROM reservation_stock WHERE id = ?', [$reservation->getId()],
        ));
    }

    public function testUneSortieSousZeroAnnuleToutLInventaire(): void
    {
        $date = new \DateTimeImmutable('-1 day');
        $sucre = $this->article('Sucre', '500', $date);
        $farine = $this->article('Farine', '500', $date);
        $inventaire = new Inventaire($date, StatutInventaire::BROUILLON);
        $ligneSucre = $inventaire->ajouterLigne($sucre, '500', '550');
        $ligneFarine = $inventaire->ajouterLigne($farine, '500', '0');
        $this->em->persist($inventaire);
        $this->ajouterMouvement($farine, '-400', $date->modify('+1 hour'));
        $this->em->flush();

        try {
            $this->validation->valider($inventaire->getId());
            self::fail('La validation devait être refusée.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('stock théorique négatif', $exception->getMessage());
        }

        self::assertSame('BROUILLON', $this->db->fetchOne('SELECT statut FROM inventaire WHERE id = ?', [$inventaire->getId()]));
        self::assertSame([], $this->variations($ligneSucre->getId()));
        self::assertSame([], $this->variations($ligneFarine->getId()));
        self::assertSame(100_000, $this->stock->soldeEnMilliUnites($farine->getId()));
    }

    private function article(string $nom, string $quantite, \DateTimeImmutable $date): ArticleStock
    {
        $article = new ArticleStock($nom, TypeArticleStock::INGREDIENT, UniteReference::G);
        $this->em->persist($article);
        $this->ajouterMouvement($article, $quantite, $date->modify('-1 hour'));

        return $article;
    }

    private function ajouterMouvement(ArticleStock $article, string $variation, \DateTimeImmutable $date): void
    {
        $inventaire = new Inventaire($date, StatutInventaire::VALIDE);
        $ligne = str_starts_with($variation, '-')
            ? $inventaire->ajouterLigne($article, substr($variation, 1), '0')
            : $inventaire->ajouterLigne($article, '0', $variation);
        $this->em->persist($inventaire);
        $this->em->persist(new MouvementStock(
            $article, $date, TypeMouvementStock::AJUSTEMENT_INVENTAIRE, $variation, ligneInventaire: $ligne,
        ));
    }

    private function variations(int $ligneId): array
    {
        return $this->db->fetchFirstColumn('SELECT variation_quantite FROM mouvement_stock WHERE ligne_inventaire_id = ?', [$ligneId]);
    }
}
