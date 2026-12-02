<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutCuisine;
use App\Enum\StatutLigneCommande;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PlatCommande
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    private string $nomPlatCommande;

    #[ORM\Column(length: 15, enumType: StatutCuisine::class)]
    private StatutCuisine $statutCuisine = StatutCuisine::A_PREPARER;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $prixReference;

    #[ORM\Column(type: 'decimal', precision: 14, scale: 6, nullable: true)]
    private ?string $coutMatiereAuService = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: LigneCommande::class, inversedBy: 'platsCommandes')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private LigneCommande $ligneCommande,
        #[ORM\ManyToOne(targetEntity: Plat::class)]
        #[ORM\JoinColumn(nullable: false)]
        private Plat $plat,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
        private string $partPrixFacture,
    ) {
        if (!preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $partPrixFacture)) {
            throw new \InvalidArgumentException('La part du prix doit être positive ou nulle, avec au plus deux décimales.');
        }

        $this->nomPlatCommande = $plat->getNom();
        $this->prixReference = $plat->getPrixCarte();
    }

    public function marquerPrete(): void
    {
        if ($this->ligneCommande->getStatut() !== StatutLigneCommande::VALIDEE) {
            throw new \DomainException('Seule une portion validée peut être marquée prête.');
        }

        $this->statutCuisine = StatutCuisine::PRETE;
    }

    public function marquerServie(string $coutMatiere): void
    {
        if ($this->statutCuisine !== StatutCuisine::PRETE) {
            throw new \DomainException('La portion doit être prête avant le service.');
        }
        if (!preg_match('/\A\d{1,8}(?:\.\d{1,6})?\z/', $coutMatiere)) {
            throw new \DomainException('Le coût matière de la portion dépasse la précision autorisée.');
        }

        $this->coutMatiereAuService = $coutMatiere;
        $this->statutCuisine = StatutCuisine::SERVIE;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLigneCommande(): LigneCommande
    {
        return $this->ligneCommande;
    }

    public function getPlat(): Plat
    {
        return $this->plat;
    }

    public function getNomPlatCommande(): string
    {
        return $this->nomPlatCommande;
    }

    public function getStatutCuisine(): StatutCuisine
    {
        return $this->statutCuisine;
    }

    public function getPrixReference(): string
    {
        return $this->prixReference;
    }

    public function getPartPrixFacture(): string
    {
        return $this->partPrixFacture;
    }

    public function getCoutMatiereAuService(): ?string
    {
        return $this->coutMatiereAuService;
    }
}
