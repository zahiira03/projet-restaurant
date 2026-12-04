<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ArticleStock;
use App\Entity\Menu;
use App\Entity\Plat;
use App\Entity\Recette;
use App\Enum\Allergene;
use App\Enum\TypeArticleStock;
use App\Enum\UniteReference;
use App\Service\AllergenesCarte;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AllergenesCarteTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $db;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $this->em->getConnection();
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('SELECT DATABASE()'), 'Utiliser une base MySQL de test dédiée.');
        $this->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        parent::tearDown();
    }

    public function testUnPlatHeriteDesAllergenesDeSesIngredientsEtDeSesPreparations(): void
    {
        $farine = $this->ingredient('Farine', [Allergene::GLUTEN]);
        $beurre = $this->ingredient('Beurre', [Allergene::LAIT]);
        $oeufs = $this->ingredient('Œufs', [Allergene::OEUFS]);
        $sel = $this->ingredient('Sel', []);
        // Pâte brisée (préparation) contenant une autre préparation : le beurre clarifié.
        $beurreClarifie = $this->preparation('Beurre clarifié', [[$beurre, '120']]);
        $pate = $this->preparation('Pâte brisée', [[$farine, '250'], [$beurreClarifie, '100'], [$sel, '2']]);
        $quiche = $this->plat('Quiche', [[$pate, '150'], [$oeufs, '2']]);

        $resume = $this->service()->pourPlat($quiche);

        self::assertSame([Allergene::GLUTEN, Allergene::OEUFS, Allergene::LAIT], $resume->allergenes);
        self::assertTrue($resume->estComplet());
        self::assertSame(['Gluten', 'Œufs', 'Lait'], $resume->libelles());
    }

    public function testUnIngredientNonVerifieRendLePlatIncompletSansMasquerLesAllergenesConnus(): void
    {
        $pates = $this->ingredient('Pâtes', [Allergene::GLUTEN]);
        $sauce = new ArticleStock('Sauce industrielle', TypeArticleStock::INGREDIENT, UniteReference::G);
        $this->em->persist($sauce);
        $vinaigre = new ArticleStock('Vinaigre', TypeArticleStock::INGREDIENT, UniteReference::ML);
        $vinaigre->rattacherCodeBarre('3017620422003');
        $this->db->executeStatement('UPDATE article_stock SET code_barre = NULL WHERE code_barre = ?', ['3017620422003']);
        $vinaigre->enregistrerAllergenesOpenFoodFacts([Allergene::SULFITES], 'Fiche incomplète', null, new \DateTimeImmutable());
        $this->em->persist($vinaigre);

        $resume = $this->service()->pourPlat($this->plat('Pâtes sauce', [[$pates, '120'], [$sauce, '50'], [$vinaigre, '5']]));

        self::assertFalse($resume->estComplet());
        self::assertSame(['Sauce industrielle', 'Vinaigre'], $resume->ingredientsAVerifier);
        self::assertSame([Allergene::GLUTEN, Allergene::SULFITES], $resume->allergenes, 'Les allergènes connus restent affichés.');
    }

    public function testAucunAllergeneConfirmeEstComplet(): void
    {
        $resume = $this->service()->pourPlat($this->plat('Salade verte', [[$this->ingredient('Laitue', []), '80']]));

        self::assertSame([], $resume->allergenes);
        self::assertTrue($resume->estComplet());
    }

    public function testUnePreparationSansRecetteEstAVerifier(): void
    {
        $fond = new ArticleStock('Fond acheté', TypeArticleStock::PREPARATION, UniteReference::ML);
        $this->em->persist($fond);

        $resume = $this->service()->pourPlat($this->plat('Risotto', [[$fond, '200']]));

        self::assertSame(['Fond acheté'], $resume->ingredientsAVerifier);
    }

    public function testUnMenuReunitLesAllergenesDeSesPlats(): void
    {
        $entree = $this->plat('Entrée poisson', [[$this->ingredient('Cabillaud', [Allergene::POISSON]), '100']]);
        $dessert = $this->plat('Dessert noisette', [[$this->ingredient('Noisettes', [Allergene::FRUITS_A_COQUE]), '30']]);
        $menu = new Menu('Formule test', '90.00', $entree);
        $menu->ajouterPlat($dessert);
        $this->em->persist($menu);
        $this->em->flush();

        $resume = $this->service()->pourMenu($menu);

        self::assertSame([Allergene::POISSON, Allergene::FRUITS_A_COQUE], $resume->allergenes);
    }

    private function service(): AllergenesCarte
    {
        $this->em->flush();

        return new AllergenesCarte($this->em);
    }

    /** @param list<Allergene> $allergenes */
    private function ingredient(string $nom, array $allergenes): ArticleStock
    {
        $article = new ArticleStock($nom.' '.bin2hex(random_bytes(3)), TypeArticleStock::INGREDIENT, UniteReference::G);
        $article->validerAllergenesParGerant($allergenes, new \DateTimeImmutable());
        $this->em->persist($article);

        return $article;
    }

    /** @param list<array{ArticleStock, string}> $composants */
    private function preparation(string $nom, array $composants): ArticleStock
    {
        $article = new ArticleStock($nom, TypeArticleStock::PREPARATION, UniteReference::G);
        $recette = new Recette($article, '1000');
        foreach ($composants as [$composant, $quantite]) {
            $recette->ajouterComposant($composant, $quantite);
        }
        $this->em->persist($article);
        $this->em->persist($recette);
        $this->em->flush();

        return $article;
    }

    /** @param list<array{ArticleStock, string}> $composants */
    private function plat(string $nom, array $composants): Plat
    {
        $recette = new Recette();
        foreach ($composants as [$composant, $quantite]) {
            $recette->ajouterComposant($composant, $quantite);
        }
        $plat = new Plat($nom.' '.bin2hex(random_bytes(3)), '50.00', $recette);
        $this->em->persist($plat);

        return $plat;
    }
}
