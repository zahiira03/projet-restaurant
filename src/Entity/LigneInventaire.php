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
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3, nullable: true)]
        private ?string $quantitePhysique,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $observation = null,
    ) {
        if (!self::quantiteValide($quantiteTheorique)) {
            throw new \InvalidArgumentException('Le stock théorique doit être positif ou nul.');
        }
        if ($quantitePhysique !== null && !self::quantiteValide($quantitePhysique)) {
            throw new \InvalidArgumentException('Le comptage doit être positif ou nul, avec trois décimales au maximum.');
        }
    }

    public static function quantiteValide(string $quantite): bool
    {
        return preg_match('/\A\d{1,9}(?:\.\d{1,3})?\z/', $quantite) === 1;
    }

    public function saisir(?string $quantite, ?string $observation): void
    {
        if ($this->inventaire->getStatut() !== \App\Enum\StatutInventaire::BROUILLON) {
            throw new \DomainException('Cet inventaire est déjà validé.');
        }
        if ($quantite !== null && !self::quantiteValide($quantite)) {
            throw new \InvalidArgumentException('Le comptage doit être positif ou nul, avec trois décimales au maximum.');
        }
        $this->quantitePhysique = $quantite;
        $this->observation = $observation;
    }

    public function getObservation(): ?string
    {
        return $this->observation;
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

    public function getQuantitePhysique(): ?string
    {
        return $this->quantitePhysique;
    }
}
