<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Fabrication
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Recette::class)]
        #[ORM\JoinColumn(nullable: false)]
        private Recette $recette,
        #[ORM\Column]
        private \DateTimeImmutable $date,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
        private string $quantiteReellementProduite,
    ) {
        if ($recette->getArticleProduit() === null) {
            throw new \InvalidArgumentException('La recette doit produire une préparation.');
        }

        if (!preg_match('/\A\d{1,9}(?:\.\d{1,3})?\z/', $quantiteReellementProduite) || (float) $quantiteReellementProduite <= 0) {
            throw new \InvalidArgumentException('La quantité produite doit être strictement positive.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecette(): Recette
    {
        return $this->recette;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getQuantiteReellementProduite(): string
    {
        return $this->quantiteReellementProduite;
    }
}
