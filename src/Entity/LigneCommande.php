<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutCuisine;
use App\Enum\StatutLigneCommande;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class LigneCommande
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 24, enumType: StatutLigneCommande::class)]
    private StatutLigneCommande $statut = StatutLigneCommande::BROUILLON;

    #[ORM\Column(length: 15, nullable: true, enumType: StatutCuisine::class)]
    private ?StatutCuisine $statutCuisine = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateConfirmationCuisine = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateService = null;

    /** @var Collection<int, PlatCommande> */
    #[ORM\OneToMany(targetEntity: PlatCommande::class, mappedBy: 'ligneCommande', cascade: ['persist'], orphanRemoval: true)]
    private Collection $platsCommandes;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Commande::class, inversedBy: 'lignes')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Commande $commande,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
        private string $prixFacture,
        #[ORM\ManyToOne(targetEntity: Plat::class)]
        private ?Plat $plat = null,
        #[ORM\ManyToOne(targetEntity: Menu::class)]
        private ?Menu $menu = null,
    ) {
        if (($plat === null) === ($menu === null)) {
            throw new \InvalidArgumentException('Une ligne doit désigner exactement un plat ou un menu.');
        }

        if (!preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $prixFacture)) {
            throw new \InvalidArgumentException('Le montant facturé doit être positif ou nul, avec au plus deux décimales.');
        }

        $this->platsCommandes = new ArrayCollection();
    }

    public function ajouterPortion(Plat $plat, string $partPrixFacture): PlatCommande
    {
        $portion = new PlatCommande($this, $plat, $partPrixFacture);
        $this->platsCommandes->add($portion);

        return $portion;
    }

    /** @return list<PlatCommande> */
    public function getPlatsCommandes(): array
    {
        return array_values($this->platsCommandes->toArray());
    }

    public function attendreFabrication(): void
    {
        if ($this->statut !== StatutLigneCommande::BROUILLON || !$this->platsCommandes->isEmpty()) {
            throw new \LogicException('Seule une ligne en brouillon sans portion peut être mise en attente.');
        }

        $this->statut = StatutLigneCommande::EN_ATTENTE_FABRICATION;
    }

    public function marquerValidee(): void
    {
        if (!in_array($this->statut, [StatutLigneCommande::BROUILLON, StatutLigneCommande::EN_ATTENTE_FABRICATION], true) || $this->platsCommandes->isEmpty()) {
            throw new \LogicException('Une ligne en attente ou en brouillon doit contenir des portions pour être validée.');
        }

        $this->statut = StatutLigneCommande::VALIDEE;
        $this->statutCuisine = StatutCuisine::A_PREPARER;
    }

    public function commencerPreparation(): void
    {
        if ($this->statut !== StatutLigneCommande::VALIDEE) {
            throw new \DomainException('Seule une ligne réservée peut être préparée.');
        }
        if ($this->statutCuisine === StatutCuisine::A_PREPARER) {
            $this->statutCuisine = StatutCuisine::EN_PREPARATION;
        }
    }

    public function confirmerCuisine(\DateTimeImmutable $date): void
    {
        if ($this->statut !== StatutLigneCommande::VALIDEE || $this->platsCommandes->isEmpty()
            || !$this->platsCommandes->forAll(static fn (int $index, PlatCommande $portion): bool => $portion->getStatutCuisine() === StatutCuisine::PRETE)) {
            throw new \DomainException('Toutes les portions de la ligne doivent être prêtes.');
        }

        $this->statutCuisine = StatutCuisine::PRETE;
        $this->dateConfirmationCuisine ??= $date;
    }

    public function marquerServie(\DateTimeImmutable $date): void
    {
        if ($this->statut !== StatutLigneCommande::VALIDEE || $this->dateConfirmationCuisine === null
            || !$this->platsCommandes->forAll(static fn (int $index, PlatCommande $portion): bool => $portion->getStatutCuisine() === StatutCuisine::SERVIE)) {
            throw new \DomainException('La ligne doit être confirmée en cuisine et toutes ses portions doivent être servies.');
        }

        $this->statut = StatutLigneCommande::SERVIE;
        $this->statutCuisine = StatutCuisine::SERVIE;
        $this->dateService = $date;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCommande(): Commande
    {
        return $this->commande;
    }

    public function getPlat(): ?Plat
    {
        return $this->plat;
    }

    public function getMenu(): ?Menu
    {
        return $this->menu;
    }

    public function getPrixFacture(): string
    {
        return $this->prixFacture;
    }

    public function getStatut(): StatutLigneCommande
    {
        return $this->statut;
    }

    public function getStatutCuisine(): ?StatutCuisine
    {
        return $this->statutCuisine;
    }

    public function getDateConfirmationCuisine(): ?\DateTimeImmutable
    {
        return $this->dateConfirmationCuisine;
    }

    public function getDateService(): ?\DateTimeImmutable
    {
        return $this->dateService;
    }
}
