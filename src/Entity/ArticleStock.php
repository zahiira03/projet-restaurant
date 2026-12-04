<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Allergene;
use App\Enum\StatutAllergenes;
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

    /** GTIN (EAN-8, UPC-A, EAN-13 ou GTIN-14) du produit acheté pour cet ingrédient. */
    #[ORM\Column(length: 14, unique: true, nullable: true)]
    private ?string $codeBarre = null;

    /** @var list<string> valeurs de {@see Allergene} */
    #[ORM\Column(type: 'json')]
    private array $allergenes = [];

    #[ORM\Column(length: 15, enumType: StatutAllergenes::class, options: ['default' => 'NON_RENSEIGNE'])]
    private StatutAllergenes $statutAllergenes = StatutAllergenes::NON_RENSEIGNE;

    /** Nom du produit trouvé sur Open Food Facts, pour que le gérant contrôle le rattachement. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $produitOpenFoodFacts = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $allergenesMisAJourLe = null;

    /** Raison pour laquelle la fiche Open Food Facts n’a pas été jugée fiable. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $motifVerificationAllergenes = null;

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

    public function getCodeBarre(): ?string
    {
        return $this->codeBarre;
    }

    /**
     * Changer de produit rend caduques les allergènes connus : ils repassent à « non renseigné ».
     */
    public function rattacherCodeBarre(?string $codeBarre): void
    {
        $codeBarre = $codeBarre === null ? null : trim($codeBarre);
        if ($codeBarre === '') {
            $codeBarre = null;
        }

        if ($codeBarre !== null) {
            if ($this->type !== TypeArticleStock::INGREDIENT) {
                throw new \DomainException('Seul un ingrédient acheté peut porter un code-barres.');
            }
            if (!self::estCodeBarreValide($codeBarre)) {
                throw new \InvalidArgumentException('Le code-barres doit compter 8, 12, 13 ou 14 chiffres avec une clé de contrôle valide.');
            }
        }

        if ($codeBarre === $this->codeBarre) {
            return;
        }

        $this->codeBarre = $codeBarre;
        $this->allergenes = [];
        $this->statutAllergenes = StatutAllergenes::NON_RENSEIGNE;
        $this->produitOpenFoodFacts = null;
        $this->allergenesMisAJourLe = null;
        $this->motifVerificationAllergenes = null;
    }

    /** Vérifie la longueur et la clé de contrôle GTIN (modulo 10, poids 3 et 1). */
    public static function estCodeBarreValide(string $code): bool
    {
        if (!preg_match('/\A(?:\d{8}|\d{12,14})\z/', $code)) {
            return false;
        }

        $somme = 0;
        $chiffres = array_reverse(str_split(substr($code, 0, -1)));
        foreach ($chiffres as $rang => $chiffre) {
            $somme += (int) $chiffre * ($rang % 2 === 0 ? 3 : 1);
        }

        return (10 - $somme % 10) % 10 === (int) substr($code, -1);
    }

    /**
     * @param list<Allergene> $allergenes
     * @param string|null     $motifVerification null quand la fiche est jugée fiable
     *
     * @return bool false si le gérant a déjà validé la liste : sa décision prime
     */
    public function enregistrerAllergenesOpenFoodFacts(array $allergenes, ?string $motifVerification, ?string $produit, \DateTimeImmutable $date): bool
    {
        if ($this->codeBarre === null) {
            throw new \DomainException('Rattachez d’abord un code-barres à cet ingrédient.');
        }
        if ($this->statutAllergenes === StatutAllergenes::VALIDE_GERANT) {
            return false;
        }

        $this->allergenes = array_map(static fn (Allergene $a): string => $a->value, Allergene::trier($allergenes));
        $this->statutAllergenes = $motifVerification === null ? StatutAllergenes::OPEN_FOOD_FACTS : StatutAllergenes::A_VERIFIER;
        $this->motifVerificationAllergenes = $motifVerification === null ? null : mb_substr($motifVerification, 0, 255);
        $this->produitOpenFoodFacts = $produit === null ? null : mb_substr($produit, 0, 255);
        $this->allergenesMisAJourLe = $date;

        return true;
    }

    /** @param list<Allergene> $allergenes liste complète, éventuellement vide (« aucun allergène » confirmé) */
    public function validerAllergenesParGerant(array $allergenes, \DateTimeImmutable $date): void
    {
        if ($this->type !== TypeArticleStock::INGREDIENT) {
            throw new \DomainException('Les allergènes se déclarent sur les ingrédients ; une préparation hérite de ses composants.');
        }

        $this->allergenes = array_map(static fn (Allergene $a): string => $a->value, Allergene::trier($allergenes));
        $this->statutAllergenes = StatutAllergenes::VALIDE_GERANT;
        $this->motifVerificationAllergenes = null;
        $this->allergenesMisAJourLe = $date;
    }

    public function getMotifVerificationAllergenes(): ?string
    {
        return $this->motifVerificationAllergenes;
    }

    /** @return list<Allergene> */
    public function getAllergenes(): array
    {
        return array_map(static fn (string $valeur): Allergene => Allergene::from($valeur), $this->allergenes);
    }

    public function getStatutAllergenes(): StatutAllergenes
    {
        return $this->statutAllergenes;
    }

    public function getProduitOpenFoodFacts(): ?string
    {
        return $this->produitOpenFoodFacts;
    }

    public function getAllergenesMisAJourLe(): ?\DateTimeImmutable
    {
        return $this->allergenesMisAJourLe;
    }
}
