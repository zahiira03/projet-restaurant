<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Entity\Inventaire;
use App\Entity\MouvementStock;
use App\Enum\StatutInventaire;
use App\Enum\TypeMouvementStock;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ValidationInventaire
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DisponibiliteStock $stock,
    ) {
    }

    /** Retourne false si l’inventaire était déjà validé. */
    public function valider(int $id, ?\DateTimeImmutable $date = null): bool
    {
        return $this->em->wrapInTransaction(function () use ($id, $date): bool {
            $inventaire = $this->em->find(Inventaire::class, $id, LockMode::PESSIMISTIC_WRITE)
                ?? throw new \DomainException('Inventaire introuvable.');
            if ($inventaire->getStatut() === StatutInventaire::VALIDE) {
                return false;
            }

            $inventaire->marquerValide();
            $ecarts = [];
            foreach ($inventaire->getLignes() as $ligne) {
                $ecart = DisponibiliteStock::convertirEnMilliUnites($ligne->getQuantitePhysique())
                    - DisponibiliteStock::convertirEnMilliUnites($ligne->getQuantiteTheorique());
                if ($ecart !== 0) {
                    $ecarts[$ligne->getArticle()->getId()] = [$ligne, $ecart];
                }
            }

            ksort($ecarts, SORT_NUMERIC);
            $articles = [];
            foreach (array_keys($ecarts) as $articleId) {
                $articles[$articleId] = $this->em->find(ArticleStock::class, $articleId, LockMode::PESSIMISTIC_WRITE);
            }

            $date ??= new \DateTimeImmutable();
            foreach ($ecarts as $articleId => [$ligne, $ecart]) {
                $article = $articles[$articleId];
                if ($ecart < 0 && $this->stock->soldeEnMilliUnites($articleId, lectureVerrouillante: true) < -$ecart) {
                    throw new \DomainException('L’ajustement rendrait le stock théorique négatif pour « '.$article->getNom().' ».');
                }

                $quantite = abs($ecart);
                $variation = sprintf('%s%d.%03d', $ecart < 0 ? '-' : '', intdiv($quantite, 1000), $quantite % 1000);
                $this->em->persist(new MouvementStock(
                    $article, $date, TypeMouvementStock::AJUSTEMENT_INVENTAIRE, $variation,
                    $article->getCoutMoyenPondere(), ligneInventaire: $ligne,
                ));
            }

            return true;
        });
    }
}
