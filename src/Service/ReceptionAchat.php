<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Achat;
use App\Entity\ArticleStock;
use App\Entity\MouvementStock;
use App\Enum\StatutAchat;
use App\Enum\TypeMouvementStock;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ReceptionAchat
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Retourne false si l'achat a déjà été réceptionné. */
    public function receptionner(int $achatId, \DateTimeImmutable $date = new \DateTimeImmutable()): bool
    {
        return $this->em->wrapInTransaction(function () use ($achatId, $date): bool {
            $achat = $this->em->find(Achat::class, $achatId, LockMode::PESSIMISTIC_WRITE);
            if ($achat === null) {
                throw new \DomainException('Achat introuvable.');
            }

            if ($achat->getStatut() === StatutAchat::RECEPTIONNE) {
                return false;
            }

            $achat->marquerReceptionne($date);

            $lignesParArticle = [];
            foreach ($achat->getLignes() as $ligne) {
                $lignesParArticle[$ligne->getArticle()->getId()][] = $ligne;
            }

            // Toutes les réceptions verrouillent les articles dans le même ordre.
            ksort($lignesParArticle, SORT_NUMERIC);
            foreach ($lignesParArticle as $articleId => $lignes) {
                $article = $this->em->find(ArticleStock::class, $articleId, LockMode::PESSIMISTIC_WRITE);
                $quantiteEntree = 0;
                $montantEntree = 0;

                foreach ($lignes as $ligne) {
                    $quantite = $ligne->getUniteAchat()->convertirQuantite($ligne->getQuantiteAchetee(), $article->getUniteReference());
                    $montant = $ligne->getMontantAchat();
                    $quantiteEntree += (int) str_replace('.', '', $quantite);
                    [$dirhams, $centimes] = explode('.', $montant, 2) + ['', ''];
                    $montantEntree += (int) ($dirhams.str_pad($centimes, 2, '0'));

                    $this->em->persist(new MouvementStock(
                        $article, $date, TypeMouvementStock::ENTREE_ACHAT, $quantite,
                        $this->coutPondere('0', '0', $quantite, $montant), ligneAchat: $ligne,
                    ));
                }

                $this->actualiserCout($article, $quantiteEntree, $montantEntree);
            }

            return true;
        });
    }

    private function actualiserCout(ArticleStock $article, int $quantiteEntree, int $montantEntree): void
    {
        // Une lecture verrouillante utilise le solde courant, même après l'attente d'un verrou.
        $solde = $this->em->getConnection()->fetchAssociative(
            'SELECT COALESCE(SUM(variation_quantite), 0) AS quantite,
                    COALESCE(SUM(variation_quantite * cout_unitaire), 0) AS valeur,
                    COUNT(*) - COUNT(cout_unitaire) AS couts_manquants
             FROM mouvement_stock WHERE article_id = ? FOR UPDATE',
            [$article->getId()],
        );
        $quantite = (string) $solde['quantite'];
        if (str_starts_with($quantite, '-')) {
            throw new \DomainException('Le stock enregistré est négatif. Régularisez-le avant la réception.');
        }

        $cout = $article->getCoutMoyenPondere();
        if (trim($quantite, '0.') === '') {
            $valeur = '0';
        } elseif ($cout !== null) {
            $valeur = (string) $this->em->getConnection()->fetchOne(
                'SELECT CAST(? AS DECIMAL(30,3)) * CAST(? AS DECIMAL(14,6))',
                [$quantite, $cout],
            );
        } else {
            // Les stocks chargés avant cette règle peuvent être valorisés par leurs mouvements.
            if ((int) $solde['couts_manquants'] !== 0 || str_starts_with((string) $solde['valeur'], '-')) {
                throw new \DomainException('La valeur du stock existant est inconnue. Régularisez-la avant la réception.');
            }

            $valeur = (string) $solde['valeur'];
        }

        $article->actualiserCoutMoyenPondere($this->coutPondere(
            $quantite,
            $valeur,
            sprintf('%d.%03d', intdiv($quantiteEntree, 1000), $quantiteEntree % 1000),
            sprintf('%d.%02d', intdiv($montantEntree, 100), $montantEntree % 100),
        ));
    }

    private function coutPondere(string $quantiteActuelle, string $valeurActuelle, string $quantiteEntree, string $montantEntree): string
    {
        return (string) $this->em->getConnection()->fetchOne(
            'SELECT CAST(ROUND(
                (CAST(? AS DECIMAL(50,24)) + CAST(? AS DECIMAL(30,2)))
                / (CAST(? AS DECIMAL(30,3)) + CAST(? AS DECIMAL(30,3))), 6
            ) AS DECIMAL(30,6))',
            [$valeurActuelle, $montantEntree, $quantiteActuelle, $quantiteEntree],
        );
    }
}
