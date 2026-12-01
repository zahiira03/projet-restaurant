<?php

declare(strict_types=1);

namespace App\Entity;


use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class LigneRecette
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Recette::class, inversedBy: 'lignes')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Recette $recette,
        #[ORM\ManyToOne(targetEntity: ArticleStock::class)]
        #[ORM\JoinColumn(nullable: false)]
        private ArticleStock $articleConsomme,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
        private string $quantite,
    ) {
        $this->modifierQuantite($quantite);
    }

    public function modifierQuantite(string $quantite): void
    {
        if (!preg_match('/\A(?=.*[1-9])\d{1,9}(?:\.\d{1,3})?\z/', $quantite)) {
            throw new \InvalidArgumentException('La quantité doit être strictement positive avec au plus trois décimales.');
        }

        $this->quantite = $quantite;
    }

    public function getRecette(): Recette
    {
        return $this->recette;
    }

    public function getArticleConsomme(): ArticleStock
    {
        return $this->articleConsomme;
    }

    public function getQuantite(): string
    {
        return $this->quantite;
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
