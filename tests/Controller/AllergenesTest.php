<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\RestaurantFixtures;
use App\Tests\OpenFoodFacts\FausseApiOpenFoodFacts;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AllergenesTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $db;
    private string $motDePasse;

    protected function setUp(): void
    {
        FausseApiOpenFoodFacts::reinitialiser();
        $this->client = self::createClient([], ['REMOTE_ADDR' => '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $em->getConnection();
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('SELECT DATABASE()'));
        $this->db->beginTransaction();
        $this->motDePasse = bin2hex(random_bytes(16));
        $this->db->executeStatement(
            "UPDATE utilisateur SET email = NULL WHERE email IN ('serveur@restaurant.example', 'cuisine@restaurant.example', 'gerant@restaurant.example')",
        );
        (new RestaurantFixtures(self::getContainer()->get(UserPasswordHasherInterface::class), 'test', $this->motDePasse))->load($em);
        $em->clear();
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        FausseApiOpenFoodFacts::reinitialiser();
        parent::tearDown();
    }

    public function testLeGerantInterrogeOpenFoodFactsPuisLaCarteAfficheLesAllergenes(): void
    {
        FausseApiOpenFoodFacts::definir('8076800195057', [
            'product_name' => 'Spaghetti n°5',
            'allergens_tags' => ['en:gluten'],
            'states_tags' => ['en:ingredients-completed'],
        ]);
        $pates = $this->idIngredient('Pâtes sèches');
        self::assertSame('8076800195057', $this->db->fetchOne('SELECT code_barre FROM article_stock WHERE id = ?', [$pates]));

        $this->ouvrirEspace('gerant');
        $this->client->request('GET', '/admin/ingredients/'.$pates.'/allergenes');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Interroger Open Food Facts');
        self::assertResponseRedirects('/admin/ingredients/'.$pates.'/allergenes', 303);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.allergenes-resume', 'Spaghetti n°5');
        self::assertSelectorTextContains('.allergenes-resume', 'Gluten');
        self::assertCount(1, FausseApiOpenFoodFacts::$appels, 'La fausse API a bien remplacé le réseau.');

        $this->client->request('GET', '/admin/plats');
        self::assertSelectorTextContains('table', 'Gluten');

        $this->deconnecter();
        $this->ouvrirEspace('serveur');
        $carte = $this->client->request('GET', '/salle');
        $bolognaise = $carte->filter('.catalogue-carte')->reduce(static fn ($carte): bool => str_contains($carte->filter('h3')->text(), 'Bolognaise'));
        self::assertCount(1, $bolognaise);
        self::assertStringContainsString('Gluten', $bolognaise->filter('.catalogue-allergenes')->text(), 'Les pâtes cuites transmettent le gluten des pâtes sèches.');
    }

    public function testUneFicheVideRestaAVerifierEtLeGerantTranche(): void
    {
        FausseApiOpenFoodFacts::definir('8005110170300', ['product_name' => 'Polpa', 'allergens_tags' => [], 'states_tags' => ['en:ingredients-completed']]);
        $tomates = $this->idIngredient('Tomates concassées');

        $this->ouvrirEspace('gerant');
        $page = $this->client->request('GET', '/admin/ingredients/'.$tomates.'/allergenes');
        $this->client->submitForm('Interroger Open Food Facts');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.allergenes-resume', 'À vérifier');
        self::assertSelectorTextContains('[role="alert"]', 'à vérifier');

        // Aucun allergène coché : le gérant confirme explicitement « aucun allergène ».
        $this->client->submitForm('Valider cette liste');
        $this->client->followRedirect();
        self::assertSame('VALIDE_GERANT', $this->db->fetchOne('SELECT statut_allergenes FROM article_stock WHERE id = ?', [$tomates]));
        self::assertSelectorTextContains('.allergenes-resume', 'Aucun (confirmé)');
    }

    public function testUnePanneDOpenFoodFactsEstSignaleeSansModifierLIngredient(): void
    {
        FausseApiOpenFoodFacts::definir('6111266962187', null);
        $lait = $this->idIngredient('Lait');

        $this->ouvrirEspace('gerant');
        $this->client->request('GET', '/admin/ingredients/'.$lait.'/allergenes');
        $this->client->submitForm('Interroger Open Food Facts');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Open Food Facts ne répond pas');
        self::assertSame('NON_RENSEIGNE', $this->db->fetchOne('SELECT statut_allergenes FROM article_stock WHERE id = ?', [$lait]));
    }

    public function testValidationManuelleExigeUnJetonEtDesAllergenesConnus(): void
    {
        $farine = $this->idIngredient('Farine');
        $this->ouvrirEspace('gerant');
        $url = '/admin/ingredients/'.$farine.'/allergenes/valider';

        $this->client->request('POST', $url, ['_token' => 'faux', 'allergenes' => ['en:gluten']]);
        self::assertResponseStatusCodeSame(403);

        $page = $this->client->request('GET', '/admin/ingredients/'.$farine.'/allergenes');
        $jeton = $page->filter('form[action="'.$url.'"] input[name="_token"]')->attr('value');
        $this->client->request('POST', $url, ['_token' => $jeton, 'allergenes' => ['en:inexistant']]);
        self::assertResponseStatusCodeSame(400);

        $this->client->request('POST', $url, ['_token' => $jeton, 'allergenes' => ['en:gluten', 'en:sesame-seeds']]);
        self::assertResponseRedirects();
        self::assertSame(['en:gluten', 'en:sesame-seeds'], json_decode((string) $this->db->fetchOne('SELECT allergenes FROM article_stock WHERE id = ?', [$farine]), true));
    }

    public function testLeFormulaireIngredientControleLeCodeBarre(): void
    {
        $this->ouvrirEspace('gerant');
        $this->client->request('GET', '/admin/ingredients/nouveau');
        $this->client->submitForm('Enregistrer', [
            'ingredient[nom]' => 'Sauce soja test',
            'ingredient[uniteReference]' => 'ML',
            'ingredient[codeBarre]' => '3017620422004',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="ingredient"]', 'clé de contrôle');

        $this->client->submitForm('Enregistrer', ['ingredient[codeBarre]' => '8076800195057']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="ingredient"]', 'déjà rattaché à « Pâtes sèches »');

        $this->client->submitForm('Enregistrer', ['ingredient[codeBarre]' => '3017620422003']);
        self::assertResponseRedirects('/admin/ingredients', 303);
        self::assertSame('NON_RENSEIGNE', $this->db->fetchOne("SELECT statut_allergenes FROM article_stock WHERE code_barre = '3017620422003'"));
    }

    public function testSeulLeGerantGereLesAllergenes(): void
    {
        $farine = $this->idIngredient('Farine');
        $this->ouvrirEspace('serveur');

        $this->client->request('GET', '/admin/ingredients/'.$farine.'/allergenes');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/ingredients/'.$farine.'/open-food-facts');
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], FausseApiOpenFoodFacts::$appels);
    }

    private function idIngredient(string $nom): int
    {
        return (int) $this->db->fetchOne("SELECT id FROM article_stock WHERE nom = ? AND type = 'INGREDIENT'", [$nom]);
    }

    private function ouvrirEspace(string $role): void
    {
        $page = $this->client->request('GET', '/login');
        $this->client->request('POST', '/login', [
            '_username' => $role.'@restaurant.example',
            '_password' => $this->motDePasse,
            '_csrf_token' => $page->filter('input[name="_csrf_token"]')->attr('value'),
        ]);
        $this->client->followRedirect();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    private function deconnecter(): void
    {
        $this->client->getCookieJar()->clear();
    }
}
