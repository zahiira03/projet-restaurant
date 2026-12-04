<?php

declare(strict_types=1);

namespace App\Tests\OpenFoodFacts;

use App\OpenFoodFacts\ClientOpenFoodFacts;
use App\OpenFoodFacts\OpenFoodFactsIndisponible;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Aucun appel réseau : les réponses reproduisent celles observées sur l’API réelle le 4 décembre 2026. */
final class ClientOpenFoodFactsTest extends TestCase
{
    public function testProduitTrouve(): void
    {
        $requetes = [];
        $client = $this->client(function (string $methode, string $url) use (&$requetes): JsonMockResponse {
            $requetes[] = [$methode, $url];

            return new JsonMockResponse(['status' => 1, 'product' => [
                'product_name' => 'Nutella',
                'product_name_fr' => 'Pâte à tartiner Nutella',
                'allergens_tags' => ['en:milk', 'en:nuts', 'en:soybeans'],
                'states_tags' => ['en:to-be-completed', 'en:ingredients-completed'],
            ]]);
        });

        $fiche = $client->chercher('3017620422003');

        self::assertNotNull($fiche);
        self::assertSame('Pâte à tartiner Nutella', $fiche->nom, 'Le nom français est préféré.');
        self::assertSame(['en:milk', 'en:nuts', 'en:soybeans'], $fiche->etiquettesAllergenes);
        self::assertTrue($fiche->ingredientsRenseignes);
        self::assertSame('GET', $requetes[0][0]);
        self::assertStringStartsWith('https://off.test/api/v2/product/3017620422003.json?fields=', $requetes[0][1]);
        self::assertStringContainsString('allergens_tags', urldecode($requetes[0][1]));
    }

    public function testFicheSansNomNiAllergenes(): void
    {
        // Réponse réelle pour 2000000000008 : « product found » mais fiche vide.
        $fiche = $this->client(new JsonMockResponse(['status' => 1, 'product' => ['code' => '2000000000008']]))->chercher('2000000000008');

        self::assertNotNull($fiche);
        self::assertNull($fiche->nom);
        self::assertSame([], $fiche->etiquettesAllergenes);
        self::assertFalse($fiche->ingredientsRenseignes);
    }

    public function testCodeInconnuEnHttp200(): void
    {
        $reponse = new JsonMockResponse(['status' => 0, 'status_verbose' => 'product not found']);
        self::assertNull($this->client($reponse)->chercher('3017620422003'));
    }

    public function testCodeInconnuEnHttp404(): void
    {
        $reponse = new JsonMockResponse(['status' => 0, 'status_verbose' => 'product not found'], ['http_code' => 404]);
        self::assertNull($this->client($reponse)->chercher('3017620422003'));
    }

    public function testErreurServeur(): void
    {
        $this->expectException(OpenFoodFactsIndisponible::class);
        $this->client(new MockResponse('Service Unavailable', ['http_code' => 503]))->chercher('3017620422003');
    }

    public function testReponseIllisible(): void
    {
        $this->expectException(OpenFoodFactsIndisponible::class);
        $this->client(new MockResponse('<html>maintenance</html>'))->chercher('3017620422003');
    }

    public function testReseauInjoignable(): void
    {
        $client = $this->client(static fn () => throw new TransportException('Timeout'));

        $this->expectException(OpenFoodFactsIndisponible::class);
        $client->chercher('3017620422003');
    }

    private function client(callable|MockResponse $reponse): ClientOpenFoodFacts
    {
        return new ClientOpenFoodFacts(new MockHttpClient($reponse, 'https://off.test'));
    }
}
