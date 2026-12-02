<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutAchat;
use App\Enum\UniteAchat;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Achat
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, LigneAchat> */
    #[ORM\OneToMany(targetEntity: LigneAchat::class, mappedBy: 'achat', cascade: ['persist'], orphanRemoval: true)]
    private Collection $lignes;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Fournisseur::class)]
        #[ORM\JoinColumn(nullable: false)]
        private Fournisseur $fournisseur,
        #[ORM\Column]
        private \DateTimeImmutable $dateAchat,
        #[ORM\Column(length: 12, enumType: StatutAchat::class)]
        private StatutAchat $statut,
        #[ORM\Column(nullable: true)]
        private ?\DateTimeImmutable $dateReception = null,
    ) {
        if (($dateReception !== null) !== ($statut === StatutAchat::RECEPTIONNE) || ($dateReception !== null && $dateReception < $dateAchat)) {
            throw new \InvalidArgumentException('Un achat réceptionné doit avoir une date de réception cohérente.');
        }

        $this->lignes = new ArrayCollection();
    }

    public function ajouterLigne(ArticleStock $article, string $quantite, UniteAchat $unite, string $montant): LigneAchat
    {
        $ligne = new LigneAchat($this, $article, $quantite, $unite, $montant);
        $this->lignes->add($ligne);

        return $ligne;
    }

    /** @return list<LigneAchat> */
    public function getLignes(): array
    {
        return array_values($this->lignes->toArray());
    }

    public function marquerReceptionne(\DateTimeImmutable $date): void
    {
        if (!in_array($this->statut, [StatutAchat::BROUILLON, StatutAchat::COMMANDE], true)) {
            throw new \DomainException('Seul un achat en brouillon ou commandé peut être réceptionné.');
        }

        if ($this->lignes->isEmpty() || $date < $this->dateAchat) {
            throw new \DomainException('La réception exige au moins une ligne et une date cohérente.');
        }

        $this->statut = StatutAchat::RECEPTIONNE;
        $this->dateReception = $date;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFournisseur(): Fournisseur
    {
        return $this->fournisseur;
    }

    public function getDateAchat(): \DateTimeImmutable
    {
        return $this->dateAchat;
    }

    public function getStatut(): StatutAchat
    {
        return $this->statut;
    }

    public function getDateReception(): ?\DateTimeImmutable
    {
        return $this->dateReception;
    }
}
