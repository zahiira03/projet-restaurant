<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RoleUtilisateur;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Utilisateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 150)]
        private string $nom,
        #[ORM\Column(length: 10, enumType: RoleUtilisateur::class)]
        private RoleUtilisateur $role,
    ) {
        if (trim($nom) === '' || mb_strlen($nom) > 150) {
            throw new \InvalidArgumentException('Le nom doit contenir entre 1 et 150 caractères.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getRole(): RoleUtilisateur
    {
        return $this->role;
    }
}
