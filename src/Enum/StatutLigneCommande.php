<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutLigneCommande: string
{
    case BROUILLON = 'BROUILLON';
    case EN_ATTENTE_FABRICATION = 'EN_ATTENTE_FABRICATION';
    case VALIDEE = 'VALIDEE';
    case SERVIE = 'SERVIE';
    case ANNULEE = 'ANNULEE';
}
