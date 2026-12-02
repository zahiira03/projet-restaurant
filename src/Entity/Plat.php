<?php

declare(strict_types=1);

namespace App\Entity;


use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Plat
{
    #[ORM\ManyToOne]
    private ?CategoriePlat $categorie = null;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 150)]
        private string $nom,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
        private string $prixCarte,
        #[ORM\OneToOne(targetEntity: Recette::class, cascade: ['persist'])]
        #[ORM\JoinColumn(nullable: false, unique: true)]
        private Recette $recette,
    ) {
        if ($recette->getArticleProduit() !== null) {
            throw new \InvalidArgumentException('Un plat doit avoir une recette par portion.');
        }

        $this->modifierCarte($nom, $prixCarte);
    }

    public function modifierCarte(string $nom, string $prixCarte): void
    {
        if (!preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $prixCarte)) {
            throw new \InvalidArgumentException('Le prix doit être positif ou nul avec au plus deux décimales.');
        }

        $this->nom = $nom;
        $this->prixCarte = $prixCarte;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getPrixCarte(): string
    {
        return $this->prixCarte;
    }

    public function getRecette(): Recette
    {
        return $this->recette;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCategorie(): ?CategoriePlat
    {
        return $this->categorie;
    }

    public function definirCategorie(?CategoriePlat $categorie): void
    {
        $this->categorie = $categorie;
    }
}
