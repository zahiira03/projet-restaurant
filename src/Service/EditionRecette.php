<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Entity\Recette;
use App\Enum\TypeArticleStock;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class EditionRecette
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<array{article: ArticleStock, quantite: string}> */
    public function composants(Recette $recette): array
    {
        return array_map(
            static fn ($ligne) => ['article' => $ligne->getArticleConsomme(), 'quantite' => $ligne->getQuantite()],
            $recette->getLignes(),
        );
    }

    /** @param list<array{article: ArticleStock, quantite: string}> $composants */
    public function appliquerComposants(Recette $recette, array $composants): void
    {
        $existants = [];
        foreach ($recette->getLignes() as $ligne) {
            $existants[$ligne->getArticleConsomme()->getId()][] = $ligne;
        }

        foreach ($composants as $composant) {
            $article = $composant['article'];
            $id = $article->getId();
            if (!empty($existants[$id])) {
                $ligne = array_shift($existants[$id]);
                $ligne->modifierQuantite($composant['quantite']);
            } else {
                $recette->ajouterComposant($article, $composant['quantite']);
            }
        }

        foreach ($existants as $lignes) {
            foreach ($lignes as $ligne) {
                $recette->retirerComposant($ligne);
            }
        }
    }

    /** @param list<array{article: ArticleStock, quantite: string}> $composants */
    public function premierComposantCyclique(ArticleStock $produit, array $composants): int|string|null
    {
        // Les éditions de préparations prennent les mêmes verrous dans le même ordre.
        $this->em->createQuery('SELECT a FROM App\Entity\ArticleStock a WHERE a.type = :type ORDER BY a.id')
            ->setParameter('type', TypeArticleStock::PREPARATION->value)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        $graphe = [];
        $liens = $this->em->createQuery(
            'SELECT IDENTITY(r.articleProduit) AS produit, IDENTITY(l.articleConsomme) AS composant
             FROM App\Entity\Recette r JOIN r.lignes l WHERE r.articleProduit IS NOT NULL'
        )->getArrayResult();
        foreach ($liens as $lien) {
            $graphe[(int) $lien['produit']][] = (int) $lien['composant'];
        }

        $cible = $produit->getId();
        foreach ($composants as $index => $composant) {
            $aVisiter = [$composant['article']->getId()];
            $visites = [];
            while ($aVisiter !== []) {
                $courant = array_pop($aVisiter);
                if ($courant === $cible) {
                    return $index;
                }

                if (!isset($visites[$courant])) {
                    $visites[$courant] = true;
                    array_push($aVisiter, ...($graphe[$courant] ?? []));
                }
            }
        }

        return null;
    }
}
