<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Les 14 allergènes à déclaration obligatoire (règlement UE 1169/2011).
 * La valeur est l’étiquette utilisée par Open Food Facts dans `allergens_tags`.
 */
enum Allergene: string
{
    case GLUTEN = 'en:gluten';
    case CRUSTACES = 'en:crustaceans';
    case OEUFS = 'en:eggs';
    case POISSON = 'en:fish';
    case ARACHIDES = 'en:peanuts';
    case SOJA = 'en:soybeans';
    case LAIT = 'en:milk';
    case FRUITS_A_COQUE = 'en:nuts';
    case CELERI = 'en:celery';
    case MOUTARDE = 'en:mustard';
    case SESAME = 'en:sesame-seeds';
    case SULFITES = 'en:sulphur-dioxide-and-sulphites';
    case LUPIN = 'en:lupin';
    case MOLLUSQUES = 'en:molluscs';

    public function libelle(): string
    {
        return match ($this) {
            self::GLUTEN => 'Gluten',
            self::CRUSTACES => 'Crustacés',
            self::OEUFS => 'Œufs',
            self::POISSON => 'Poisson',
            self::ARACHIDES => 'Arachides',
            self::SOJA => 'Soja',
            self::LAIT => 'Lait',
            self::FRUITS_A_COQUE => 'Fruits à coque',
            self::CELERI => 'Céleri',
            self::MOUTARDE => 'Moutarde',
            self::SESAME => 'Sésame',
            self::SULFITES => 'Sulfites',
            self::LUPIN => 'Lupin',
            self::MOLLUSQUES => 'Mollusques',
        };
    }

    /**
     * @param iterable<self> $allergenes
     *
     * @return list<self> sans doublon, dans l’ordre de déclaration de l’enum
     */
    public static function trier(iterable $allergenes): array
    {
        $presents = [];
        foreach ($allergenes as $allergene) {
            $presents[$allergene->value] = true;
        }

        return array_values(array_filter(self::cases(), static fn (self $a): bool => isset($presents[$a->value])));
    }
}
