<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Enum\Allergene;
use App\Enum\StatutAllergenes;
use App\Enum\TypeArticleStock;
use App\OpenFoodFacts\ClientOpenFoodFacts;
use App\OpenFoodFacts\FicheProduit;
use App\OpenFoodFacts\OpenFoodFactsIndisponible;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Traduit une fiche Open Food Facts en allergènes d’ingrédient.
 *
 * Règle de prudence : seule une fiche complète et cohérente est jugée fiable.
 * Une liste vide n’est jamais lue comme « sans allergène » : le gérant doit le confirmer.
 */
final class SynchronisationAllergenes
{
    public const MOTIF_INTROUVABLE = 'Code-barres inconnu d’Open Food Facts.';
    public const MOTIF_LISTE_VIDE = 'Aucun allergène déclaré : l’absence d’information ne prouve pas l’absence d’allergène.';
    public const MOTIF_INGREDIENTS_INCOMPLETS = 'La liste d’ingrédients de la fiche est marquée incomplète.';
    public const MOTIF_ETIQUETTES_INCONNUES = 'Étiquettes d’allergènes non reconnues : %s.';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClientOpenFoodFacts $client,
    ) {
    }

    /**
     * @return array{allergenes: list<Allergene>, motif: string|null, produit: string|null}
     */
    public static function interpreter(?FicheProduit $fiche): array
    {
        if ($fiche === null) {
            return ['allergenes' => [], 'motif' => self::MOTIF_INTROUVABLE, 'produit' => null];
        }

        $connus = $inconnues = [];
        foreach ($fiche->etiquettesAllergenes as $etiquette) {
            $allergene = Allergene::tryFrom($etiquette);
            if ($allergene === null) {
                $inconnues[] = $etiquette;
            } else {
                $connus[] = $allergene;
            }
        }

        $motif = match (true) {
            $inconnues !== [] => sprintf(self::MOTIF_ETIQUETTES_INCONNUES, implode(', ', $inconnues)),
            $fiche->etiquettesAllergenes === [] => self::MOTIF_LISTE_VIDE,
            !$fiche->ingredientsRenseignes => self::MOTIF_INGREDIENTS_INCOMPLETS,
            default => null,
        };

        return ['allergenes' => Allergene::trier($connus), 'motif' => $motif, 'produit' => $fiche->nom];
    }

    /**
     * Interroge Open Food Facts hors transaction, puis enregistre le résultat sous verrou.
     *
     * @throws OpenFoodFactsIndisponible l’ingrédient reste alors inchangé
     * @throws \DomainException          ingrédient introuvable ou sans code-barres
     */
    public function synchroniser(int $articleId, ?\DateTimeImmutable $date = null): StatutAllergenes
    {
        $article = $this->em->find(ArticleStock::class, $articleId);
        if ($article === null || $article->getType() !== TypeArticleStock::INGREDIENT) {
            throw new \DomainException('Ingrédient introuvable.');
        }
        $code = $article->getCodeBarre() ?? throw new \DomainException('Rattachez d’abord un code-barres à cet ingrédient.');

        $resultat = self::interpreter($this->client->chercher($code));
        $date ??= new \DateTimeImmutable();

        return $this->em->wrapInTransaction(function () use ($article, $code, $resultat, $date): StatutAllergenes {
            $this->em->refresh($article, LockMode::PESSIMISTIC_WRITE);
            // Le code-barres a pu changer pendant l’appel réseau : on n’écrit pas une fiche périmée.
            if ($article->getCodeBarre() === $code) {
                $article->enregistrerAllergenesOpenFoodFacts($resultat['allergenes'], $resultat['motif'], $resultat['produit'], $date);
            }

            return $article->getStatutAllergenes();
        });
    }

    /** @return list<int> identifiants des ingrédients à interroger */
    public function ingredientsASynchroniser(bool $tous): array
    {
        $statuts = $tous
            ? [StatutAllergenes::NON_RENSEIGNE, StatutAllergenes::A_VERIFIER, StatutAllergenes::OPEN_FOOD_FACTS]
            : [StatutAllergenes::NON_RENSEIGNE];

        return array_map('intval', $this->em->createQueryBuilder()
            ->select('a.id')
            ->from(ArticleStock::class, 'a')
            ->where('a.type = :type')
            ->andWhere('a.codeBarre IS NOT NULL')
            ->andWhere('a.statutAllergenes IN (:statuts)')
            ->setParameter('type', TypeArticleStock::INGREDIENT)
            ->setParameter('statuts', $statuts)
            ->orderBy('a.id')
            ->getQuery()
            ->getSingleColumnResult());
    }
}
