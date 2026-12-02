<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutCuisine: string
{
    case A_PREPARER = 'A_PREPARER';
    case EN_PREPARATION = 'EN_PREPARATION';
    case PRETE = 'PRETE';
    case SERVIE = 'SERVIE';
}
