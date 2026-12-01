<?php

declare(strict_types=1);

namespace App\Enum;

enum UniteAchat: string
{
    case G = 'G';
    case KG = 'KG';
    case ML = 'ML';
    case L = 'L';
    case PIECE = 'PIECE';

    public function uniteReference(): UniteReference
    {
        return match ($this) {
            self::G, self::KG => UniteReference::G,
            self::ML, self::L => UniteReference::ML,
            self::PIECE => UniteReference::PIECE,
        };
    }
}
