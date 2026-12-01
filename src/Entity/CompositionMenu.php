<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_composition_menu_plat', columns: ['menu_id', 'plat_id'])]
class CompositionMenu
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $quantite;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Menu::class, inversedBy: 'composition')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Menu $menu,
        #[ORM\ManyToOne(targetEntity: Plat::class)]
        #[ORM\JoinColumn(nullable: false)]
        private Plat $plat,
        int $quantite,
    ) {
        $this->modifierQuantite($quantite);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMenu(): Menu
    {
        return $this->menu;
    }

    public function getPlat(): Plat
    {
        return $this->plat;
    }

    public function getQuantite(): int
    {
        return $this->quantite;
    }

    public function modifierQuantite(int $quantite): void
    {
        if ($quantite < 1) {
            throw new \InvalidArgumentException('La quantité doit être au moins égale à un.');
        }

        $this->quantite = $quantite;
    }
}
