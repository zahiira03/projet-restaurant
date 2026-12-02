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

    public function convertirQuantite(string $quantite, UniteReference $cible): string
    {
        if ($this->uniteReference() !== $cible) {
            throw new \InvalidArgumentException('Cette unité d’achat est incompatible avec l’unité de référence.');
        }

        if (!preg_match('/\A(?=.*[1-9])\d{1,9}(?:\.\d{1,3})?\z/', $quantite)) {
            throw new \InvalidArgumentException('La quantité reçue doit être strictement positive.');
        }

        [$entier, $fraction] = explode('.', $quantite, 2) + ['', ''];
        $milliUnites = (int) ($entier.str_pad($fraction, 3, '0'));
        if (in_array($this, [self::KG, self::L], true)) {
            $milliUnites *= 1000;
        }

        if ($milliUnites > 999_999_999_999) {
            throw new \InvalidArgumentException('La quantité convertie dépasse la capacité du stock.');
        }

        return sprintf('%d.%03d', intdiv($milliUnites, 1000), $milliUnites % 1000);
    }

    public function uniteReference(): UniteReference
    {
        return match ($this) {
            self::G, self::KG => UniteReference::G,
            self::ML, self::L => UniteReference::ML,
            self::PIECE => UniteReference::PIECE,
        };
    }
}
