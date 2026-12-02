<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutReservationStock;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_reservation_portion_article', columns: ['plat_commande_id', 'article_id'])]
class ReservationStock
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: PlatCommande::class)]
        #[ORM\JoinColumn(nullable: false)]
        private PlatCommande $platCommande,
        #[ORM\ManyToOne(targetEntity: ArticleStock::class)]
        #[ORM\JoinColumn(nullable: false)]
        private ArticleStock $article,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
        private string $quantiteReservee,
        #[ORM\Column(length: 10, enumType: StatutReservationStock::class)]
        private StatutReservationStock $statut,
    ) {
        if (!preg_match('/\A\d{1,9}(?:\.\d{1,3})?\z/', $quantiteReservee) || (float) $quantiteReservee <= 0) {
            throw new \InvalidArgumentException('La quantité réservée doit être strictement positive.');
        }
    }

    public function consommer(): void
    {
        if ($this->statut !== StatutReservationStock::ACTIVE) {
            throw new \DomainException('La réservation doit être active au service.');
        }

        $this->statut = StatutReservationStock::CONSOMMEE;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlatCommande(): PlatCommande
    {
        return $this->platCommande;
    }

    public function getArticle(): ArticleStock
    {
        return $this->article;
    }

    public function getQuantiteReservee(): string
    {
        return $this->quantiteReservee;
    }

    public function getStatut(): StatutReservationStock
    {
        return $this->statut;
    }
}
