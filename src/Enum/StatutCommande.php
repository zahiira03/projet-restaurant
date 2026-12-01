<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutCommande: string
{
    case BROUILLON = 'BROUILLON';
    case VALIDEE = 'VALIDEE';
    case SERVIE = 'SERVIE';
    case ANNULEE = 'ANNULEE';
}
