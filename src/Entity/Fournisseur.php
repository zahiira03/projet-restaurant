<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Fournisseur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 150)]
        private string $nom,
        #[ORM\Column(length: 255)]
        private string $contact,
    ) {
        $this->modifierCoordonnees($nom, $contact);
    }

    public function modifierCoordonnees(string $nom, string $contact): void
    {
        if (trim($nom) === '' || trim($contact) === '') {
            throw new \InvalidArgumentException('Le nom et le contact du fournisseur sont obligatoires.');
        }

        $this->nom = $nom;
        $this->contact = $contact;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getContact(): string
    {
        return $this->contact;
    }
}
