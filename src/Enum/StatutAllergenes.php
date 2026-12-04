<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutAllergenes: string
{
    /** Aucun code-barres, ou Open Food Facts pas encore interrogé. */
    case NON_RENSEIGNE = 'NON_RENSEIGNE';
    /** Fiche introuvable, vide, incomplète ou incohérente : le gérant doit trancher. */
    case A_VERIFIER = 'A_VERIFIER';
    /** Allergènes repris d’une fiche Open Food Facts exploitable. */
    case OPEN_FOOD_FACTS = 'OPEN_FOOD_FACTS';
    /** Liste saisie ou confirmée par le gérant ; prime sur Open Food Facts. */
    case VALIDE_GERANT = 'VALIDE_GERANT';

    public function estFiable(): bool
    {
        return $this === self::OPEN_FOOD_FACTS || $this === self::VALIDE_GERANT;
    }

    public function libelle(): string
    {
        return match ($this) {
            self::NON_RENSEIGNE => 'Non renseigné',
            self::A_VERIFIER => 'À vérifier',
            self::OPEN_FOOD_FACTS => 'Open Food Facts',
            self::VALIDE_GERANT => 'Validé par le gérant',
        };
    }
}
