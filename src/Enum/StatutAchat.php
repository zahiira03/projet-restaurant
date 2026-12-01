<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutAchat: string
{
    case BROUILLON = 'BROUILLON';
    case COMMANDE = 'COMMANDE';
    case RECEPTIONNE = 'RECEPTIONNE';
    case ANNULE = 'ANNULE';

    public function libelle(): string
    {
        return match ($this) {
            self::BROUILLON => 'Brouillon',
            self::COMMANDE => 'Commandé',
            self::RECEPTIONNE => 'Réceptionné',
            self::ANNULE => 'Annulé',
        };
    }
}
