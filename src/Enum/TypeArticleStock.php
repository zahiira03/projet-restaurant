<?php

declare(strict_types=1);

namespace App\Enum;

enum TypeArticleStock: string
{
    case INGREDIENT = 'INGREDIENT';
    case PREPARATION = 'PREPARATION';
}
