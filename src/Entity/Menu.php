<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Menu
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, CompositionMenu> */
    #[ORM\OneToMany(targetEntity: CompositionMenu::class, mappedBy: 'menu', cascade: ['persist'], orphanRemoval: true)]
    private Collection $composition;

    public function __construct(
        #[ORM\Column(length: 150)]
        private string $nom,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
        private string $prixMenu,
        Plat $premierPlat,
        int $quantite = 1,
    ) {
        $this->modifierCarte($nom, $prixMenu);
        $this->composition = new ArrayCollection();
        $this->ajouterPlat($premierPlat, $quantite);
    }

    public function modifierCarte(string $nom, string $prixMenu): void
    {
        if (trim($nom) === '') {
            throw new \InvalidArgumentException('Le nom du menu est obligatoire.');
        }

        if (!preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $prixMenu)) {
            throw new \InvalidArgumentException('Le prix doit être positif ou nul avec au plus deux décimales.');
        }

        $this->nom = $nom;
        $this->prixMenu = $prixMenu;
    }

    public function retirerPlat(CompositionMenu $ligne): void
    {
        $this->composition->removeElement($ligne);
    }

    public function ajouterPlat(Plat $plat, int $quantite = 1): CompositionMenu
    {
        foreach ($this->composition as $ligne) {
            if ($ligne->getPlat() === $plat) {
                throw new \InvalidArgumentException('Ce plat figure déjà dans le menu. Modifiez sa quantité.');
            }
        }

        $ligne = new CompositionMenu($this, $plat, $quantite);
        $this->composition->add($ligne);

        return $ligne;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getPrixMenu(): string
    {
        return $this->prixMenu;
    }

    /** @return list<CompositionMenu> */
    public function getComposition(): array
    {
        return array_values($this->composition->toArray());
    }
}
