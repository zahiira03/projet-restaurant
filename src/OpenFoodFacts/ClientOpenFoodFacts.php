<?php

declare(strict_types=1);

namespace App\OpenFoodFacts;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Lecture d’une fiche produit par code-barres (API v2, sans authentification).
 *
 * @see https://openfoodfacts.github.io/openfoodfacts-server/api/
 */
final class ClientOpenFoodFacts
{
    private const CHAMPS = 'code,product_name,product_name_fr,allergens_tags,states_tags';

    public function __construct(private readonly HttpClientInterface $openFoodFactsClient)
    {
    }

    /**
     * @return FicheProduit|null null si Open Food Facts ne connaît pas ce code-barres
     *
     * @throws OpenFoodFactsIndisponible
     */
    public function chercher(string $codeBarre): ?FicheProduit
    {
        try {
            $reponse = $this->openFoodFactsClient->request('GET', '/api/v2/product/'.rawurlencode($codeBarre).'.json', [
                'query' => ['fields' => self::CHAMPS],
            ]);
            // Un code inconnu répond 404 ou 200 avec status = 0 selon les cas : on lit le corps dans les deux.
            if ($reponse->getStatusCode() >= 500) {
                throw new OpenFoodFactsIndisponible(sprintf('Open Food Facts a répondu %d.', $reponse->getStatusCode()));
            }
            $donnees = $reponse->toArray(false);
        } catch (ExceptionInterface $exception) {
            throw new OpenFoodFactsIndisponible('Open Food Facts est injoignable : '.$exception->getMessage(), previous: $exception);
        }

        if (($donnees['status'] ?? 0) !== 1 || !is_array($donnees['product'] ?? null)) {
            return null;
        }

        $produit = $donnees['product'];
        $nom = $produit['product_name_fr'] ?? null;
        if (!is_string($nom) || trim($nom) === '') {
            $nom = $produit['product_name'] ?? null;
        }
        $etats = is_array($produit['states_tags'] ?? null) ? $produit['states_tags'] : [];
        $allergenes = is_array($produit['allergens_tags'] ?? null) ? $produit['allergens_tags'] : [];

        return new FicheProduit(
            $codeBarre,
            is_string($nom) && trim($nom) !== '' ? trim($nom) : null,
            array_values(array_filter($allergenes, 'is_string')),
            in_array('en:ingredients-completed', $etats, true),
        );
    }
}
