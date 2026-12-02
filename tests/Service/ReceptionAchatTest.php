<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Achat;
use App\Entity\ArticleStock;
use App\Entity\Fournisseur;
use App\Entity\MouvementStock;
use App\Enum\StatutAchat;
use App\Enum\TypeArticleStock;
use App\Enum\TypeMouvementStock;
use App\Enum\UniteAchat;
use App\Enum\UniteReference;
use App\Service\ReceptionAchat;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ReceptionAchatTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $db;
    private ReceptionAchat $reception;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $this->em->getConnection();
        $base = (string) $this->db->fetchOne('SELECT DATABASE()');
        self::assertStringEndsWith('_test', $base, 'Utiliser une base MySQL de test dédiée.');
        self::assertStringStartsWith('8.', (string) $this->db->fetchOne('SELECT VERSION()'));
        $this->reception = self::getContainer()->get(ReceptionAchat::class);
        $this->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        parent::tearDown();
    }

    public function testReceptionConserveLaFactureEtPondereLeCoutSansDoublon(): void
    {
        $farine = $this->article('Farine test', UniteReference::G);
        $huile = $this->article('Huile test', UniteReference::ML);
        $premier = $this->achat();
        $premier->ajouterLigne($farine, '5', UniteAchat::KG, '50');
        $this->em->flush();
        self::assertTrue($this->reception->receptionner($premier->getId(), new \DateTimeImmutable('2026-12-01 09:45:00')));

        $second = $this->achat(StatutAchat::COMMANDE);
        $second->ajouterLigne($farine, '2', UniteAchat::KG, '24');
        $second->ajouterLigne($farine, '3', UniteAchat::KG, '36');
        $second->ajouterLigne($huile, '1.025', UniteAchat::L, '10.25');
        $this->em->flush();
        $id = $second->getId();
        $date = new \DateTimeImmutable('2026-12-01 10:00:00');
        self::assertTrue($this->reception->receptionner($id, $date));
        self::assertFalse($this->reception->receptionner($id, $date->modify('+1 day')));

        $this->em->clear();
        $second = $this->em->find(Achat::class, $id);
        self::assertSame(StatutAchat::RECEPTIONNE, $second->getStatut());
        self::assertEquals($date, $second->getDateReception());
        $lignes = $this->db->fetchAllAssociative(
            'SELECT l.quantite_achetee, l.unite_achat, l.montant_achat, m.variation_quantite, m.cout_unitaire
             FROM ligne_achat l JOIN mouvement_stock m ON m.ligne_achat_id = l.id WHERE l.achat_id = ? ORDER BY l.id',
            [$id],
        );
        self::assertSame([
            ['quantite_achetee' => '2.000', 'unite_achat' => 'KG', 'montant_achat' => '24.00', 'variation_quantite' => '2000.000', 'cout_unitaire' => '0.012000'],
            ['quantite_achetee' => '3.000', 'unite_achat' => 'KG', 'montant_achat' => '36.00', 'variation_quantite' => '3000.000', 'cout_unitaire' => '0.012000'],
            ['quantite_achetee' => '1.025', 'unite_achat' => 'L', 'montant_achat' => '10.25', 'variation_quantite' => '1025.000', 'cout_unitaire' => '0.010000'],
        ], $lignes);
        self::assertSame('0.011000', $this->cout($farine->getId()));
        self::assertSame('0.010000', $this->cout($huile->getId()));
        self::assertSame('10000.000', $this->db->fetchOne(
            'SELECT SUM(variation_quantite) FROM mouvement_stock WHERE article_id = ?', [$farine->getId()],
        ));
    }

    public function testValoriseUnStockHistoriqueSansCoutMoyenEnregistre(): void
    {
        $farine = $this->article('Farine historique test', UniteReference::G);
        $fournisseur = new Fournisseur('Fournisseur historique test', 'historique@example.test');
        $this->em->persist($fournisseur);
        $date = new \DateTimeImmutable('2026-11-30 12:00:00');
        $historique = new Achat($fournisseur, $date, StatutAchat::RECEPTIONNE, $date);
        $ligne = $historique->ajouterLigne($farine, '5', UniteAchat::KG, '50');
        $this->em->persist($historique);
        $this->em->persist(new MouvementStock(
            $farine, $date, TypeMouvementStock::ENTREE_ACHAT, '5000', '0.010000', ligneAchat: $ligne,
        ));
        $this->em->persist(new MouvementStock($farine, $date, TypeMouvementStock::PERTE, '-1000', '0.010000', motifPerte: 'Test'));
        $achat = $this->achat();
        $achat->ajouterLigne($farine, '1', UniteAchat::KG, '15');
        $this->em->flush();
        self::assertNull($this->cout($farine->getId()));
        self::assertTrue($this->reception->receptionner($achat->getId(), new \DateTimeImmutable('2026-12-01 10:00:00')));
        self::assertSame('0.011000', $this->cout($farine->getId()));
    }

    public function testAnnuleTouteLaReceptionSiUneConversionDepasseLaCapacite(): void
    {
        $farine = $this->article('Farine test', UniteReference::G);
        $huile = $this->article('Huile test', UniteReference::ML);
        $achat = $this->achat();
        $achat->ajouterLigne($farine, '5', UniteAchat::KG, '60');
        $achat->ajouterLigne($huile, '1000000', UniteAchat::L, '10');
        $this->em->flush();
        $id = $achat->getId();

        try {
            $this->reception->receptionner($id, new \DateTimeImmutable('2026-12-01 10:00:00'));
            self::fail('La conversion hors capacité devait être refusée.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('capacité', $e->getMessage());
        }

        self::assertSame('BROUILLON', $this->db->fetchOne('SELECT statut FROM achat WHERE id = ?', [$id]));
        self::assertNull($this->cout($farine->getId()));
        self::assertSame(0, (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM mouvement_stock m JOIN ligne_achat l ON l.id = m.ligne_achat_id WHERE l.achat_id = ?', [$id],
        ));
    }

    public function testRefuseUneLigneDevenueIncompatibleSansModifierLAchat(): void
    {
        $article = $this->article('Article test', UniteReference::G);
        $achat = $this->achat();
        $achat->ajouterLigne($article, '5', UniteAchat::KG, '60');
        $this->em->flush();
        $this->db->executeStatement("UPDATE article_stock SET unite_reference = 'ML' WHERE id = ?", [$article->getId()]);

        try {
            $this->reception->receptionner($achat->getId(), new \DateTimeImmutable('2026-12-01 10:00:00'));
            self::fail('Une unité incompatible devait être refusée.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('incompatible', $e->getMessage());
        }
        self::assertSame('BROUILLON', $this->db->fetchOne('SELECT statut FROM achat WHERE id = ?', [$achat->getId()]));
    }

    private function article(string $nom, UniteReference $unite): ArticleStock
    {
        $article = new ArticleStock($nom, TypeArticleStock::INGREDIENT, $unite);
        $this->em->persist($article);

        return $article;
    }

    private function achat(StatutAchat $statut = StatutAchat::BROUILLON): Achat
    {
        $fournisseur = new Fournisseur('Fournisseur test', 'achats@example.test');
        $this->em->persist($fournisseur);
        $achat = new Achat($fournisseur, new \DateTimeImmutable('2026-12-01 09:00:00'), $statut);
        $this->em->persist($achat);

        return $achat;
    }

    private function cout(int $articleId): ?string
    {
        return $this->db->fetchOne('SELECT cout_moyen_pondere FROM article_stock WHERE id = ?', [$articleId]);
    }
}
