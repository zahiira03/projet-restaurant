<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UniteAchat;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class LigneAchat
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Achat::class, inversedBy: 'lignes')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Achat $achat,
        #[ORM\ManyToOne(targetEntity: ArticleStock::class)]
        #[ORM\JoinColumn(nullable: false)]
        private ArticleStock $article,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
        private string $quantiteAchetee,
        #[ORM\Column(length: 5, enumType: UniteAchat::class)]
        private UniteAchat $uniteAchat,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
        private string $montantAchat,
    ) {
        if (!preg_match('/\A\d{1,9}(?:\.\d{1,3})?\z/', $quantiteAchetee) || (float) $quantiteAchetee <= 0) {
            throw new \InvalidArgumentException('La quantité achetée doit être strictement positive.');
        }

        if (!preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $montantAchat)) {
            throw new \InvalidArgumentException('Le montant doit être positif ou nul avec au plus deux décimales.');
        }

        if ($uniteAchat->uniteReference() !== $article->getUniteReference()) {
            throw new \InvalidArgumentException('Cette unité d’achat est incompatible avec l’unité de référence.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAchat(): Achat
    {
        return $this->achat;
    }

    public function getArticle(): ArticleStock
    {
        return $this->article;
    }

    public function getQuantiteAchetee(): string
    {
        return $this->quantiteAchetee;
    }

    public function getUniteAchat(): UniteAchat
    {
        return $this->uniteAchat;
    }

    public function getMontantAchat(): string
    {
        return $this->montantAchat;
    }
}
