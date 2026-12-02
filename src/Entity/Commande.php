<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutCommande;
use App\Enum\StatutLigneCommande;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Commande
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(length: 10, enumType: StatutCommande::class)]
    private StatutCommande $statut = StatutCommande::BROUILLON;

    /** @var Collection<int, LigneCommande> */
    #[ORM\OneToMany(targetEntity: LigneCommande::class, mappedBy: 'commande', cascade: ['persist'], orphanRemoval: true)]
    private Collection $lignes;

    public function __construct(
        #[ORM\Column]
        private int $numeroTable,
        #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
        #[ORM\JoinColumn(nullable: false)]
        private Utilisateur $saisiePar,
        ?\DateTimeImmutable $dateCreation = null,
    ) {
        if ($numeroTable < 1) {
            throw new \InvalidArgumentException('Le numéro de table doit être positif.');
        }

        $this->dateCreation = $dateCreation ?? new \DateTimeImmutable();
        $this->lignes = new ArrayCollection();
    }

    public function ajouterLigne(string $prixFacture, ?Plat $plat = null, ?Menu $menu = null): LigneCommande
    {
        $ligne = new LigneCommande($this, $prixFacture, $plat, $menu);
        $this->lignes->add($ligne);

        return $ligne;
    }

    public function retirerLigne(LigneCommande $ligne): void
    {
        if ($this->statut !== StatutCommande::BROUILLON || $ligne->getStatut() !== StatutLigneCommande::BROUILLON
            || !$this->lignes->removeElement($ligne)) {
            throw new \DomainException('Seule une ligne en brouillon de cette commande peut être retirée.');
        }
    }

    /** @return list<LigneCommande> */
    public function getLignes(): array
    {
        return array_values($this->lignes->toArray());
    }

    public function marquerValidee(): void
    {
        if ($this->statut !== StatutCommande::BROUILLON || $this->lignes->isEmpty()) {
            throw new \LogicException('Seule une commande en brouillon avec des lignes peut être validée.');
        }

        foreach ($this->lignes as $ligne) {
            if ($ligne->getStatut() !== StatutLigneCommande::VALIDEE) {
                throw new \LogicException('Toutes les lignes doivent être validées.');
            }
        }

        $this->statut = StatutCommande::VALIDEE;
    }

    public function marquerServieSiComplete(): void
    {
        if ($this->statut === StatutCommande::VALIDEE
            && $this->lignes->forAll(static fn (int $index, LigneCommande $ligne): bool => $ligne->getStatut() === StatutLigneCommande::SERVIE)) {
            $this->statut = StatutCommande::SERVIE;
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumeroTable(): int
    {
        return $this->numeroTable;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getStatut(): StatutCommande
    {
        return $this->statut;
    }

    public function getSaisiePar(): Utilisateur
    {
        return $this->saisiePar;
    }
}
