<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypeArticleStock;
use App\Enum\UniteReference;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ArticleStock
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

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

    public function getId(): ?int
    {
        return $this->id;
    }
}
