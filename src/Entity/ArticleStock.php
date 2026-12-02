<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypeArticleStock;
use App\Enum\UniteReference;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ArticleStock
{
    #[ORM\ManyToOne]
    private ?CategorieIngredient $categorie = null;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public const FORMAT_SEUIL = '/\A\d{1,9}(?:\.\d{1,3})?\z/';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3, nullable: true)]
    private ?string $seuilReapprovisionnement = null;

    public function __construct(
        #[ORM\Column(length: 150)]
        private string $nom,
        #[ORM\Column(length: 11, enumType: TypeArticleStock::class)]
        private TypeArticleStock $type,
        #[ORM\Column(length: 5, enumType: UniteReference::class)]
        private UniteReference $uniteReference,
        #[ORM\Column(type: 'decimal', precision: 14, scale: 6, nullable: true)]
        private ?string $coutMoyenPondere = null,
    ) {
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function renommer(string $nom): void
    {
        $this->nom = $nom;
    }

    public function changerUniteReference(UniteReference $unite): void
    {
        $this->uniteReference = $unite;
    }

    public function getType(): TypeArticleStock
    {
        return $this->type;
    }

    public function getUniteReference(): UniteReference
    {
        return $this->uniteReference;
    }

    public function getCoutMoyenPondere(): ?string
    {
        return $this->coutMoyenPondere;
    }

    public function actualiserCoutMoyenPondere(string $cout): void
    {
        if (!preg_match('/\A\d{1,8}(?:\.\d{1,6})?\z/', $cout)) {
            throw new \InvalidArgumentException('Le coût moyen pondéré dépasse la précision autorisée.');
        }

        $this->coutMoyenPondere = $cout;
    }

    public function getSeuilReapprovisionnement(): ?string
    {
        return $this->seuilReapprovisionnement;
    }

    public function definirSeuilReapprovisionnement(?string $seuil): void
    {
        if ($seuil !== null && ($this->type !== TypeArticleStock::INGREDIENT || !preg_match(self::FORMAT_SEUIL, $seuil))) {
            throw new \InvalidArgumentException('Le seuil doit être une quantité positive ou nulle dans l’unité de référence de l’ingrédient.');
        }

        $this->seuilReapprovisionnement = $seuil;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCategorie(): ?CategorieIngredient
    {
        return $this->categorie;
    }

    public function definirCategorie(?CategorieIngredient $categorie): void
    {
        if ($categorie !== null && $this->getType() !== TypeArticleStock::INGREDIENT) {
            throw new \DomainException('Seul un ingrédient peut recevoir une catégorie.');
        }

        $this->categorie = $categorie;
    }
}
