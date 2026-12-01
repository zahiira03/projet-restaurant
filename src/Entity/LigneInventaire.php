<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_inventaire_article', columns: ['inventaire_id', 'article_id'])]
class LigneInventaire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Inventaire::class, inversedBy: 'lignes')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Inventaire $inventaire,
        #[ORM\ManyToOne(targetEntity: ArticleStock::class)]
        #[ORM\JoinColumn(nullable: false)]
        private ArticleStock $article,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
        private string $quantiteTheorique,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
        private string $quantitePhysique,
    ) {
        if (!preg_match('/\A\d{1,9}(?:\.\d{1,3})?\z/', $quantiteTheorique) || !preg_match('/\A\d{1,9}(?:\.\d{1,3})?\z/', $quantitePhysique)) {
            throw new \InvalidArgumentException('Les quantités d’inventaire doivent être positives ou nulles.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInventaire(): Inventaire
    {
        return $this->inventaire;
    }

    public function getArticle(): ArticleStock
    {
        return $this->article;
    }

    public function getQuantiteTheorique(): string
    {
        return $this->quantiteTheorique;
    }

    public function getQuantitePhysique(): string
    {
        return $this->quantitePhysique;
    }
}
