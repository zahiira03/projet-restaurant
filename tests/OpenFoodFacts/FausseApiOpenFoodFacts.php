<?php

declare(strict_types=1);

namespace App\Tests\OpenFoodFacts;

use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Remplace le réseau dans l’environnement de test (voir config/packages/framework.yaml) :
 * aucun test ne dépend de la disponibilité d’Open Food Facts.
 */
final class FausseApiOpenFoodFacts
{
    /** @var array<string, array<string, mixed>|null> fiche par code-barres ; null = panne simulée */
    private static array $fiches = [];

    /** @var list<string> URL demandées, pour les assertions */
    public static array $appels = [];

    /** @param array<string, mixed>|null $produit */
    public static function definir(string $codeBarre, ?array $produit): void
    {
        self::$fiches[$codeBarre] = $produit;
    }

    public static function reinitialiser(): void
    {
        self::$fiches = [];
        self::$appels = [];
    }

    public function __invoke(string $methode, string $url): ResponseInterface
    {
        self::$appels[] = $url;
        if (!preg_match('#/api/v2/product/(\d+)\.json#', $url, $correspondance)) {
            return new MockResponse('Not Found', ['http_code' => 404]);
        }

        $code = $correspondance[1];
        if (!array_key_exists($code, self::$fiches)) {
            return new JsonMockResponse(['code' => $code, 'status' => 0, 'status_verbose' => 'product not found']);
        }
        if (self::$fiches[$code] === null) {
            return new MockResponse('Service Unavailable', ['http_code' => 503]);
        }

        return new JsonMockResponse(['code' => $code, 'status' => 1, 'product' => self::$fiches[$code]]);
    }
}
