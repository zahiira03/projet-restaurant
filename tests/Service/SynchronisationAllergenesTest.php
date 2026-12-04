<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ArticleStock;
use App\Enum\Allergene;
use App\Enum\StatutAllergenes;
use App\Enum\TypeArticleStock;
use App\Enum\UniteReference;
use App\OpenFoodFacts\ClientOpenFoodFacts;
use App\OpenFoodFacts\FicheProduit;
use App\OpenFoodFacts\OpenFoodFactsIndisponible;
use App\Service\SynchronisationAllergenes;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SynchronisationAllergenesTest extends KernelTestCase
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

    public function testFicheCompleteEtCoherenteEstFiable(): void
    {
        $resultat = SynchronisationAllergenes::interpreter(new FicheProduit('8076800195057', 'Spaghetti n°5', ['en:gluten'], true));

        self::assertSame([Allergene::GLUTEN], $resultat['allergenes']);
        self::assertNull($resultat['motif']);
        self::assertSame('Spaghetti n°5', $resultat['produit']);
    }

    public function testProduitIntrouvableEstAVerifier(): void
    {
        $resultat = SynchronisationAllergenes::interpreter(null);

        self::assertSame([], $resultat['allergenes']);
        self::assertSame(SynchronisationAllergenes::MOTIF_INTROUVABLE, $resultat['motif']);
    }

    public function testListeVideNeVeutPasDireSansAllergene(): void
    {
        // Cas réel : 6111242100817, « Le Lait demi écrémé », ingrédients complets mais aucun allergène déclaré.
        $resultat = SynchronisationAllergenes::interpreter(new FicheProduit('6111242100817', 'Le Lait demi écrémé', [], true));

        self::assertSame(SynchronisationAllergenes::MOTIF_LISTE_VIDE, $resultat['motif']);
    }

    public function testEtiquetteInconnueRendLaFicheIncoherenteSansPerdreLesAllergenesConnus(): void
    {
        $resultat = SynchronisationAllergenes::interpreter(new FicheProduit('3017620422003', null, ['en:milk', 'fr:lait-de-chamelle'], true));

        self::assertSame([Allergene::LAIT], $resultat['allergenes']);
        self::assertStringContainsString('fr:lait-de-chamelle', (string) $resultat['motif']);
    }

    public function testIngredientsIncompletsRendentLaFicheAVerifier(): void
    {
        $resultat = SynchronisationAllergenes::interpreter(new FicheProduit('3017620422003', null, ['en:milk'], false));

        self::assertSame([Allergene::LAIT], $resultat['allergenes']);
        self::assertSame(SynchronisationAllergenes::MOTIF_INGREDIENTS_INCOMPLETS, $resultat['motif']);
    }

    public function testSynchroniserEnregistreLaFiche(): void
    {
        $article = $this->ingredient('8076800195057');
        $service = $this->service(new JsonMockResponse(['status' => 1, 'product' => [
            'product_name' => 'Spaghetti n°5',
            'allergens_tags' => ['en:gluten'],
            'states_tags' => ['en:ingredients-completed'],
        ]]));

        self::assertSame(StatutAllergenes::OPEN_FOOD_FACTS, $service->synchroniser($article->getId(), new \DateTimeImmutable('2026-12-04 10:00')));

        $ligne = $this->ligne($article);
        self::assertSame('OPEN_FOOD_FACTS', $ligne['statut_allergenes']);
        self::assertSame(['en:gluten'], json_decode($ligne['allergenes'], true));
        self::assertSame('Spaghetti n°5', $ligne['produit_open_food_facts']);
        self::assertSame('2026-12-04 10:00:00', $ligne['allergenes_mis_ajour_le']);
    }

    public function testPanneDOpenFoodFactsLaisseLIngredientInchange(): void
    {
        $article = $this->ingredient('8076800195057');
        $article->validerAllergenesParGerant([Allergene::GLUTEN], new \DateTimeImmutable('2026-12-01'));
        $article->rattacherCodeBarre('3017620422003');
        $article->enregistrerAllergenesOpenFoodFacts([Allergene::LAIT], null, 'Ancienne fiche', new \DateTimeImmutable('2026-12-01'));
        $this->em->flush();
        $avant = $this->ligne($article);

        try {
            $this->service(new MockResponse('', ['http_code' => 503]))->synchroniser($article->getId());
            self::fail('Une panne doit être signalée.');
        } catch (OpenFoodFactsIndisponible) {
        }

        self::assertSame($avant, $this->ligne($article));
    }

    public function testUneNouvelleLectureNEcrasePasLaValidationDuGerant(): void
    {
        $article = $this->ingredient('6111242100817');
        $article->validerAllergenesParGerant([Allergene::LAIT], new \DateTimeImmutable('2026-12-01'));
        $this->em->flush();

        $statut = $this->service(new JsonMockResponse(['status' => 1, 'product' => ['allergens_tags' => [], 'states_tags' => ['en:ingredients-completed']]]))
            ->synchroniser($article->getId());

        self::assertSame(StatutAllergenes::VALIDE_GERANT, $statut);
        self::assertSame(['en:milk'], json_decode($this->ligne($article)['allergenes'], true));
    }

    public function testUnCodeBarreChangePendantLAppelNEstPasEcraseParLAncienneFiche(): void
    {
        $article = $this->ingredient('8076800195057');
        $id = $article->getId();
        $service = $this->service(function () use ($id): JsonMockResponse {
            // Pendant l’appel réseau, le gérant rattache un autre produit.
            $this->db->update('article_stock', ['code_barre' => '3017620422003'], ['id' => $id]);

            return new JsonMockResponse(['status' => 1, 'product' => ['allergens_tags' => ['en:gluten'], 'states_tags' => ['en:ingredients-completed']]]);
        });

        self::assertSame(StatutAllergenes::NON_RENSEIGNE, $service->synchroniser($id));
        self::assertSame('[]', $this->ligne($article)['allergenes']);
    }

    public function testSeulsLesIngredientsAvecCodeBarreSontASynchroniser(): void
    {
        $avecCode = $this->ingredient('8076800195057');
        $valide = $this->ingredient('3017620422003');
        $valide->validerAllergenesParGerant([], new \DateTimeImmutable());
        $sansCode = $this->ingredient(null);
        $this->em->flush();

        $service = $this->service(new JsonMockResponse([]));
        $nouveaux = $service->ingredientsASynchroniser(false);
        $tous = $service->ingredientsASynchroniser(true);

        self::assertContains($avecCode->getId(), $nouveaux);
        self::assertNotContains($sansCode->getId(), $tous);
        self::assertNotContains($valide->getId(), $tous, 'Une validation du gérant n’est jamais réinterrogée.');
    }

    public function testSynchroniserSansCodeBarreEstRefuse(): void
    {
        $article = $this->ingredient(null);

        $this->expectException(\DomainException::class);
        $this->service(new JsonMockResponse([]))->synchroniser($article->getId());
    }

    private function service(callable|MockResponse $reponse): SynchronisationAllergenes
    {
        return new SynchronisationAllergenes($this->em, new ClientOpenFoodFacts(new MockHttpClient($reponse, 'https://off.test')));
    }

    private function ingredient(?string $code): ArticleStock
    {
        // Les fixtures de la base de test peuvent déjà utiliser ces codes réels : on les libère dans la transaction.
        if ($code !== null) {
            $this->db->executeStatement('UPDATE article_stock SET code_barre = NULL WHERE code_barre = ?', [$code]);
        }
        $article = new ArticleStock('Ingrédient OFF '.bin2hex(random_bytes(4)), TypeArticleStock::INGREDIENT, UniteReference::G);
        $article->rattacherCodeBarre($code);
        $this->em->persist($article);
        $this->em->flush();

        return $article;
    }

    /** @return array<string, mixed> */
    private function ligne(ArticleStock $article): array
    {
        return $this->db->fetchAssociative(
            'SELECT code_barre, allergenes, statut_allergenes, produit_open_food_facts, allergenes_mis_ajour_le, motif_verification_allergenes FROM article_stock WHERE id = ?',
            [$article->getId()],
        );
    }
}
