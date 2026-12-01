<?php

declare(strict_types=1);

namespace App\Enum;

enum RoleUtilisateur: string
{
    case SERVEUR = 'SERVEUR';
    case CUISINE = 'CUISINE';
    case GERANT = 'GERANT';
}
