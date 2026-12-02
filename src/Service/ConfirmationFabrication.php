<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Entity\Fabrication;
use App\Entity\MouvementStock;
use App\Enum\StatutLigneCommande;
use App\Enum\TypeMouvementStock;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ConfirmationFabrication
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DisponibiliteStock $stock,
        private readonly ValidationLigneCommande $validation,
    ) {
    }

    public function confirmer(int $id): bool
    {
        $confirmee = $this->em->wrapInTransaction(function () use ($id): bool {
            $fabrication = $this->em->find(Fabrication::class, $id, LockMode::PESSIMISTIC_WRITE);
            if ($fabrication === null) {
                throw new \DomainException('Fabrication introuvable.');
            }

            $db = $this->em->getConnection();
            // Le verrou du lot sérialise les confirmations avant la première lecture du journal.
            if ($db->fetchOne('SELECT id FROM mouvement_stock WHERE fabrication_id = ? AND type = ? LIMIT 1', [
                $id, TypeMouvementStock::PRODUCTION_FABRICATION->value,
            ]) !== false) {
                return false;
            }

            $recette = $fabrication->getRecette();
            $produitId = $recette->getArticleProduit()?->getId();
            $consommations = [];
            foreach ($recette->getLignes() as $ligne) {
                $articleId = $ligne->getArticleConsomme()->getId();
                $consommations[$articleId] = ($consommations[$articleId] ?? 0)
                    + DisponibiliteStock::convertirEnMilliUnites($ligne->getQuantite());
            }
            if ($produitId === null || $consommations === [] || isset($consommations[$produitId])) {
                throw new \DomainException('La fabrication exige une préparation et des composants distincts du produit.');
            }

            $ids = [...array_keys($consommations), $produitId];
            sort($ids, SORT_NUMERIC);
            $articles = [];
            foreach ($ids as $articleId) {
                $articles[$articleId] = $this->em->find(ArticleStock::class, $articleId, LockMode::PESSIMISTIC_WRITE);
            }

            $valeurLot = '0';
            $date = $fabrication->getDate();
            foreach ($consommations as $articleId => $milliUnites) {
                $article = $articles[$articleId];
                if ($milliUnites > 999_999_999_999 || $this->stock->enMilliUnites($articleId, lectureVerrouillante: true) < $milliUnites) {
                    throw new \DomainException('Stock disponible insuffisant ou quantité hors limites pour « '.$article->getNom().' ».');
                }

                $cout = $article->getCoutMoyenPondere();
                if ($cout === null) {
                    throw new \DomainException('Coût moyen inconnu pour « '.$article->getNom().' ».');
                }
                $quantite = sprintf('%d.%03d', intdiv($milliUnites, 1000), $milliUnites % 1000);
                $valeurLot = (string) $db->fetchOne(
                    'SELECT CAST(? AS DECIMAL(50,9)) + CAST(? AS DECIMAL(12,3)) * CAST(? AS DECIMAL(14,6))',
                    [$valeurLot, $quantite, $cout],
                );
                $this->em->persist(new MouvementStock(
                    $article, $date, TypeMouvementStock::CONSOMMATION_FABRICATION, '-'.$quantite, $cout,
                    fabrication: $fabrication,
                ));
            }

            $produit = $articles[$produitId];
            $rendement = $fabrication->getQuantiteReellementProduite();
            $coutLot = (string) $db->fetchOne(
                'SELECT CAST(ROUND(CAST(? AS DECIMAL(50,18)) / CAST(? AS DECIMAL(12,3)), 6) AS DECIMAL(30,6))',
                [$valeurLot, $rendement],
            );
            $solde = $db->fetchAssociative(
                'SELECT COALESCE(SUM(variation_quantite), 0) AS quantite,
                        COALESCE(SUM(variation_quantite * cout_unitaire), 0) AS valeur,
                        COUNT(*) - COUNT(cout_unitaire) AS couts_manquants
                 FROM mouvement_stock WHERE article_id = ? FOR UPDATE',
                [$produitId],
            );
            $quantiteExistante = (string) $solde['quantite'];
            $coutExistant = $produit->getCoutMoyenPondere();
            if (str_starts_with($quantiteExistante, '-') || (
                trim($quantiteExistante, '0.') !== '' && $coutExistant === null
                && ((int) $solde['couts_manquants'] !== 0 || str_starts_with((string) $solde['valeur'], '-'))
            )) {
                throw new \DomainException('Le stock de la préparation ne peut pas être valorisé.');
            }

            $valeurExistante = match (true) {
                trim($quantiteExistante, '0.') === '' => '0',
                $coutExistant === null => (string) $solde['valeur'],
                default => (string) $db->fetchOne(
                    'SELECT CAST(? AS DECIMAL(30,3)) * CAST(? AS DECIMAL(14,6))',
                    [$quantiteExistante, $coutExistant],
                ),
            };
            $coutPondere = (string) $db->fetchOne(
                'SELECT CAST(ROUND(
                    (CAST(? AS DECIMAL(50,18)) + CAST(? AS DECIMAL(50,18)))
                    / (CAST(? AS DECIMAL(30,3)) + CAST(? AS DECIMAL(12,3))), 6) AS DECIMAL(30,6))',
                [$valeurExistante, $valeurLot, $quantiteExistante, $rendement],
            );
            $produit->actualiserCoutMoyenPondere($coutPondere);
            $this->em->persist(new MouvementStock(
                $produit, $date, TypeMouvementStock::PRODUCTION_FABRICATION, $rendement, $coutLot,
                fabrication: $fabrication,
            ));

            return true;
        });

        // Libérer les verrous du lot avant de prendre ceux des commandes, dans leur ordre habituel.
        $lignes = $this->em->getConnection()->fetchFirstColumn(
            'SELECT id FROM ligne_commande WHERE statut = ? ORDER BY id',
            [StatutLigneCommande::EN_ATTENTE_FABRICATION->value],
        );
        foreach ($lignes as $ligneId) {
            $this->validation->valider((int) $ligneId);
        }

        return $confirmee;
    }
}
