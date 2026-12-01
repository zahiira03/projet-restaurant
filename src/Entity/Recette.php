<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypeArticleStock;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Recette
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, LigneRecette> */
    #[ORM\OneToMany(targetEntity: LigneRecette::class, mappedBy: 'recette', cascade: ['persist'], orphanRemoval: true)]
    private Collection $lignes;

    public function __construct(
        #[ORM\OneToOne(targetEntity: ArticleStock::class)]
        #[ORM\JoinColumn(name: 'article_produit_id', nullable: true, unique: true)]
        private ?ArticleStock $articleProduit = null,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 3, nullable: true)]
        private ?string $rendementPrevu = null,
    ) {
        if (($articleProduit === null) !== ($rendementPrevu === null)) {
            throw new \InvalidArgumentException('Le produit et le rendement doivent être définis ensemble.');
        }

        if ($articleProduit !== null && $articleProduit->getType() !== TypeArticleStock::PREPARATION) {
            throw new \InvalidArgumentException('La recette de fabrication doit produire une préparation.');
        }

        if ($rendementPrevu !== null) {
            $this->modifierRendement($rendementPrevu);
        }

        $this->lignes = new ArrayCollection();
    }

    public function modifierRendement(string $rendement): void
    {
        if ($this->articleProduit === null || !preg_match('/\A(?=.*[1-9])\d{1,9}(?:\.\d{1,3})?\z/', $rendement)) {
            throw new \InvalidArgumentException('Le rendement doit être strictement positif avec au plus trois décimales.');
        }

        $this->rendementPrevu = $rendement;
    }

    public function retirerComposant(LigneRecette $ligne): void
    {
        $this->lignes->removeElement($ligne);
    }

    public function ajouterComposant(ArticleStock $article, string $quantite): LigneRecette
    {
        if ($article === $this->articleProduit) {
            throw new \InvalidArgumentException('Une recette ne peut pas consommer son propre produit.');
        }

        $ligne = new LigneRecette($this, $article, $quantite);
        $this->lignes->add($ligne);

        return $ligne;
    }

    /** @return list<LigneRecette> */
    public function getLignes(): array
    {
        return array_values($this->lignes->toArray());
    }

    public function getArticleProduit(): ?ArticleStock
    {
        return $this->articleProduit;
    }

    public function getRendementPrevu(): ?string
    {
        return $this->rendementPrevu;
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
