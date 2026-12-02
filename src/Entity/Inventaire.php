<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutInventaire;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Inventaire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, LigneInventaire> */
    #[ORM\OneToMany(targetEntity: LigneInventaire::class, mappedBy: 'inventaire', cascade: ['persist'], orphanRemoval: true)]
    private Collection $lignes;

    public function __construct(
        #[ORM\Column]
        private \DateTimeImmutable $dateComptage,
        #[ORM\Column(length: 10, enumType: StatutInventaire::class)]
        private StatutInventaire $statut,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $motif = null,
    ) {
        $this->lignes = new ArrayCollection();
    }

    public function ajouterLigne(ArticleStock $article, string $theorique, ?string $physique, ?string $observation = null): LigneInventaire
    {
        foreach ($this->lignes as $ligne) {
            if ($ligne->getArticle() === $article) {
                throw new \InvalidArgumentException('Cet article figure déjà dans l’inventaire.');
            }
        }

        $ligne = new LigneInventaire($this, $article, $theorique, $physique, $observation);
        $this->lignes->add($ligne);

        return $ligne;
    }

    /** @return list<LigneInventaire> */
    public function getLignes(): array
    {
        return array_values($this->lignes->toArray());
    }

    public function marquerValide(): void
    {
        if ($this->statut !== StatutInventaire::BROUILLON || $this->lignes->isEmpty()) {
            throw new \DomainException('Seul un inventaire en brouillon contenant des lignes peut être validé.');
        }

        foreach ($this->lignes as $ligne) {
            if ($ligne->getQuantitePhysique() === null) {
                throw new \DomainException('Tous les articles sélectionnés doivent être comptés.');
            }
        }

        $this->statut = StatutInventaire::VALIDE;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function modifierMotif(?string $motif): void
    {
        $this->verifierBrouillon();
        $this->motif = $motif;
    }

    public function retirerLigne(LigneInventaire $ligne): void
    {
        $this->verifierBrouillon();
        $this->lignes->removeElement($ligne);
    }

    private function verifierBrouillon(): void
    {
        if ($this->statut !== StatutInventaire::BROUILLON) {
            throw new \DomainException('Cet inventaire est déjà validé.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDateComptage(): \DateTimeImmutable
    {
        return $this->dateComptage;
    }

    public function getStatut(): StatutInventaire
    {
        return $this->statut;
    }
}
