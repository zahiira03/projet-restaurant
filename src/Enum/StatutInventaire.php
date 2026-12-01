<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutInventaire: string
{
    case BROUILLON = 'BROUILLON';
    case VALIDE = 'VALIDE';
}
