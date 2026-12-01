<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypeMouvementStock;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class MouvementStock
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: ArticleStock::class)]
        #[ORM\JoinColumn(nullable: false)]
        private ArticleStock $article,
        #[ORM\Column]
        private \DateTimeImmutable $date,
        #[ORM\Column(length: 25, enumType: TypeMouvementStock::class)]
        private TypeMouvementStock $type,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
        private string $variationQuantite,
        #[ORM\Column(type: 'decimal', precision: 14, scale: 6, nullable: true)]
        private ?string $coutUnitaire = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $motifPerte = null,
        #[ORM\OneToOne(targetEntity: LigneAchat::class)]
        #[ORM\JoinColumn(nullable: true, unique: true)]
        private ?LigneAchat $ligneAchat = null,
        #[ORM\ManyToOne(targetEntity: Fabrication::class)]
        #[ORM\JoinColumn(nullable: true)]
        private ?Fabrication $fabrication = null,
        #[ORM\OneToOne(targetEntity: LigneInventaire::class)]
        #[ORM\JoinColumn(nullable: true, unique: true)]
        private ?LigneInventaire $ligneInventaire = null,
        #[ORM\OneToOne(targetEntity: ReservationStock::class)]
        #[ORM\JoinColumn(nullable: true, unique: true)]
        private ?ReservationStock $reservationStock = null,
    ) {
        if (!preg_match('/\A-?\d{1,9}(?:\.\d{1,3})?\z/', $variationQuantite) || (float) $variationQuantite === 0.0) {
            throw new \InvalidArgumentException('Le mouvement doit avoir une variation non nulle.');
        }

        $sources = (int) ($ligneAchat !== null) + (int) ($fabrication !== null)
            + (int) ($ligneInventaire !== null) + (int) ($reservationStock !== null);
        $sourceValide = match ($type) {
            TypeMouvementStock::ENTREE_ACHAT => $ligneAchat?->getArticle() === $article && (float) $variationQuantite > 0,
            TypeMouvementStock::CONSOMMATION_FABRICATION => $fabrication !== null && (float) $variationQuantite < 0,
            TypeMouvementStock::PRODUCTION_FABRICATION => $fabrication?->getRecette()->getArticleProduit() === $article && (float) $variationQuantite > 0,
            TypeMouvementStock::AJUSTEMENT_INVENTAIRE => $ligneInventaire?->getArticle() === $article,
            TypeMouvementStock::SORTIE_SERVICE => $reservationStock?->getArticle() === $article && (float) $variationQuantite < 0,
            TypeMouvementStock::PERTE => ($reservationStock === null || $reservationStock->getArticle() === $article)
                && $sources === (int) ($reservationStock !== null)
                && (float) $variationQuantite < 0 && trim($motifPerte ?? '') !== '',
        };

        if (!$sourceValide || $sources > 1 || ($type !== TypeMouvementStock::PERTE && $motifPerte !== null)) {
            throw new \InvalidArgumentException('La source, le sens ou le motif du mouvement est incompatible avec son type.');
        }

        if ($coutUnitaire !== null && !preg_match('/\A\d{1,8}(?:\.\d{1,6})?\z/', $coutUnitaire)) {
            throw new \InvalidArgumentException('Le coût unitaire doit être positif ou nul avec au plus six décimales.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getArticle(): ArticleStock
    {
        return $this->article;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getType(): TypeMouvementStock
    {
        return $this->type;
    }

    public function getVariationQuantite(): string
    {
        return $this->variationQuantite;
    }

    public function getCoutUnitaire(): ?string
    {
        return $this->coutUnitaire;
    }

    public function getMotifPerte(): ?string
    {
        return $this->motifPerte;
    }

    public function getLigneAchat(): ?LigneAchat
    {
        return $this->ligneAchat;
    }

    public function getFabrication(): ?Fabrication
    {
        return $this->fabrication;
    }

    public function getLigneInventaire(): ?LigneInventaire
    {
        return $this->ligneInventaire;
    }

    public function getReservationStock(): ?ReservationStock
    {
        return $this->reservationStock;
    }
}
