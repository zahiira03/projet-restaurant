<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class CategorieIngredient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150, unique: true)]
    private string $nom;

    public function __construct(string $nom)
    {
        $this->renommer($nom);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function renommer(string $nom): void
    {
        $nom = trim($nom);
        if ($nom === '' || mb_strlen($nom) > 150) {
            throw new \InvalidArgumentException('Le nom doit contenir entre 1 et 150 caractères.');
        }
        $this->nom = $nom;
    }
}
