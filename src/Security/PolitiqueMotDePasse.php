<?php

declare(strict_types=1);

namespace App\Security;

final class PolitiqueMotDePasse
{
    private const MOTS_DE_PASSE_REFUSES = [
        '123456789012',
        '1234567890123456',
        'administrateur',
        'administrator',
        'bonjour123456',
        'motdepasse123',
        'password1234',
        'password12345',
        'qwerty123456',
        'restaurant123',
    ];

    public function erreur(#[\SensitiveParameter] ?string $motDePasse): ?string
    {
        if ($motDePasse === null || strlen($motDePasse) < 12 || strlen($motDePasse) > 72) {
            return 'Un mot de passe de 12 à 72 octets est requis.';
        }

        if (str_contains($motDePasse, "\0") || trim($motDePasse) === '') {
            return 'Le mot de passe ne peut pas être vide ou contenir un octet nul.';
        }

        if (in_array(strtolower(trim($motDePasse)), self::MOTS_DE_PASSE_REFUSES, true)) {
            return 'Ce mot de passe est trop courant. Choisissez-en un autre.';
        }

        return null;
    }
}
