<?php

declare(strict_types=1);

namespace App\OpenFoodFacts;

/** Données utiles d’une fiche Open Food Facts, sans interprétation métier. */
final readonly class FicheProduit
{
    /** @param list<string> $etiquettesAllergenes valeurs brutes de `allergens_tags` */
    public function __construct(
        public string $codeBarre,
        public ?string $nom,
        public array $etiquettesAllergenes,
        public bool $ingredientsRenseignes,
    ) {
    }
}
