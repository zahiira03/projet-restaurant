<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\ArticleStock;
use App\Enum\Allergene;
use App\Enum\StatutAllergenes;
use App\Enum\TypeArticleStock;
use App\Enum\UniteReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticleStockAllergenesTest extends TestCase
{
    public static function codesValides(): iterable
    {
        // Codes réels relevés sur Open Food Facts.
        yield 'EAN-13 Nutella' => ['3017620422003'];
        yield 'EAN-13 pâtes' => ['8076800195057'];
        yield 'EAN-13 lait marocain' => ['6111266962187'];
        yield 'EAN-8' => ['40879345'];
        yield 'UPC-A' => ['036000291452'];
        yield 'GTIN-14' => ['13017620422000'];
    }

    #[DataProvider('codesValides')]
    public function testCodeBarreValide(string $code): void
    {
        self::assertTrue(ArticleStock::estCodeBarreValide($code));
    }

    public static function codesInvalides(): iterable
    {
        yield 'clé de contrôle fausse' => ['3017620422004'];
        yield 'trop court' => ['12345'];
        yield 'longueur 9' => ['123456789'];
        yield 'lettres' => ['30176204220AB'];
        yield 'espaces internes' => ['3017620 422003'];
        yield 'vide' => [''];
    }

    #[DataProvider('codesInvalides')]
    public function testCodeBarreInvalide(string $code): void
    {
        self::assertFalse(ArticleStock::estCodeBarreValide($code));
    }

    public function testRattacherUnCodeInvalideEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->ingredient()->rattacherCodeBarre('3017620422004');
    }

    public function testUnePreparationNePortePasDeCodeBarre(): void
    {
        $sauce = new ArticleStock('Sauce', TypeArticleStock::PREPARATION, UniteReference::G);

        $this->expectException(\DomainException::class);
        $sauce->rattacherCodeBarre('3017620422003');
    }

    public function testChangerDeCodeBarreEffaceLesAllergenesDeLAncienProduit(): void
    {
        $ingredient = $this->ingredient();
        $ingredient->rattacherCodeBarre(' 3017620422003 ');
        self::assertSame('3017620422003', $ingredient->getCodeBarre(), 'Les espaces autour sont retirés.');
        $ingredient->enregistrerAllergenesOpenFoodFacts([Allergene::LAIT], null, 'Produit A', new \DateTimeImmutable());

        $ingredient->rattacherCodeBarre('3017620422003');
        self::assertSame(StatutAllergenes::OPEN_FOOD_FACTS, $ingredient->getStatutAllergenes(), 'Même code : rien ne change.');

        $ingredient->rattacherCodeBarre('8076800195057');
        self::assertSame(StatutAllergenes::NON_RENSEIGNE, $ingredient->getStatutAllergenes());
        self::assertSame([], $ingredient->getAllergenes());
        self::assertNull($ingredient->getProduitOpenFoodFacts());

        $ingredient->rattacherCodeBarre('');
        self::assertNull($ingredient->getCodeBarre());
    }

    public function testUneFicheNonFiableEstAVerifierAvecSonMotif(): void
    {
        $ingredient = $this->ingredient();
        $ingredient->rattacherCodeBarre('3017620422003');
        $ingredient->enregistrerAllergenesOpenFoodFacts([Allergene::SOJA, Allergene::LAIT, Allergene::LAIT], 'Motif', null, new \DateTimeImmutable());

        self::assertSame(StatutAllergenes::A_VERIFIER, $ingredient->getStatutAllergenes());
        self::assertSame('Motif', $ingredient->getMotifVerificationAllergenes());
        self::assertSame([Allergene::SOJA, Allergene::LAIT], $ingredient->getAllergenes(), 'Sans doublon, dans l’ordre de l’enum.');
    }

    public function testLaValidationDuGerantPrimeSurOpenFoodFacts(): void
    {
        $ingredient = $this->ingredient();
        $ingredient->rattacherCodeBarre('3017620422003');
        $ingredient->validerAllergenesParGerant([Allergene::GLUTEN], new \DateTimeImmutable());

        self::assertFalse($ingredient->enregistrerAllergenesOpenFoodFacts([], 'Fiche vide', null, new \DateTimeImmutable()));
        self::assertSame(StatutAllergenes::VALIDE_GERANT, $ingredient->getStatutAllergenes());
        self::assertSame([Allergene::GLUTEN], $ingredient->getAllergenes());
    }

    public function testOpenFoodFactsExigeUnCodeBarre(): void
    {
        $this->expectException(\DomainException::class);
        $this->ingredient()->enregistrerAllergenesOpenFoodFacts([], null, null, new \DateTimeImmutable());
    }

    private function ingredient(): ArticleStock
    {
        return new ArticleStock('Ingrédient', TypeArticleStock::INGREDIENT, UniteReference::G);
    }
}
