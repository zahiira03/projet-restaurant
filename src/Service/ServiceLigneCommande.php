<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Entity\MouvementStock;
use App\Entity\ReservationStock;
use App\Enum\StatutCommande;
use App\Enum\StatutCuisine;
use App\Enum\StatutLigneCommande;
use App\Enum\StatutReservationStock;
use App\Enum\TypeMouvementStock;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;

final class ServiceLigneCommande
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DisponibiliteStock $stock,
    ) {
    }

    /** @param list<int> $lignes */
    public function commencerPreparation(array $lignes): void
    {
        $this->agirSurLignesCuisine($lignes, static fn (LigneCommande $ligne) => $ligne->commencerPreparation());
    }

    /** @param list<int> $lignes */
    public function confirmerLignesCuisine(array $lignes, ?\DateTimeImmutable $date = null): void
    {
        $date ??= new \DateTimeImmutable();
        $this->agirSurLignesCuisine($lignes, static fn (LigneCommande $ligne) => $ligne->confirmerCuisine($date));
    }

    private function agirSurLignesCuisine(array $lignes, callable $action): void
    {
        if ($lignes === []) {
            throw new \DomainException('Aucune ligne réservée à traiter.');
        }
        sort($lignes, SORT_NUMERIC);
        $this->em->wrapInTransaction(function () use ($lignes, $action): void {
            foreach ($lignes as $id) {
                $action($this->verrouillerLigne($id));
            }
        });
    }

    public function marquerPortionPrete(int $ligneId, int $portionId): void
    {
        $this->em->wrapInTransaction(function () use ($ligneId, $portionId): void {
            $ligne = $this->verrouillerLigne($ligneId);
            foreach ($ligne->getPlatsCommandes() as $portion) {
                if ($portion->getId() === $portionId) {
                    $ligne->commencerPreparation();
                    $portion->marquerPrete();

                    return;
                }
            }

            throw new \DomainException('Cette portion ne fait pas partie de la ligne.');
        });
    }

    public function confirmerCuisine(int $ligneId): void
    {
        $this->confirmerLignesCuisine([$ligneId]);
    }

    /** Retourne false lorsque la ligne a déjà été servie. */
    public function servir(int $ligneId, ?\DateTimeImmutable $date = null): bool
    {
        return $this->em->wrapInTransaction(function () use ($ligneId, $date): bool {
            $ligne = $this->verrouillerLigne($ligneId);
            if ($ligne->getStatut() === StatutLigneCommande::SERVIE) {
                return false;
            }

            $commande = $this->em->find(Commande::class, $ligne->getCommande()->getId(), LockMode::PESSIMISTIC_WRITE);
            if ($commande->getStatut() !== StatutCommande::VALIDEE || $ligne->getStatut() !== StatutLigneCommande::VALIDEE
                || $ligne->getStatutCuisine() !== StatutCuisine::PRETE || $ligne->getDateConfirmationCuisine() === null) {
                throw new \DomainException('La commande doit être validée et la cuisine doit confirmer la ligne avant le service.');
            }

            $portions = $ligne->getPlatsCommandes();
            if ($portions === []) {
                throw new \DomainException('La ligne doit contenir au moins une portion.');
            }

            $reservations = $this->em->getRepository(ReservationStock::class)->findBy(['platCommande' => $portions]);
            $totaux = $parPortion = $idsReservations = [];
            foreach ($reservations as $reservation) {
                if ($reservation->getStatut() !== StatutReservationStock::ACTIVE) {
                    throw new \DomainException('Toutes les réservations de la ligne doivent être actives.');
                }

                $articleId = $reservation->getArticle()->getId();
                $quantite = DisponibiliteStock::convertirEnMilliUnites($reservation->getQuantiteReservee());
                $totaux[$articleId] = ($totaux[$articleId] ?? 0) + $quantite;
                $idsReservations[$articleId][] = $reservation->getId();
                $parPortion[$reservation->getPlatCommande()->getId()][] = $reservation;
            }
            foreach ($portions as $portion) {
                if ($portion->getStatutCuisine() !== StatutCuisine::PRETE || !isset($parPortion[$portion->getId()])) {
                    throw new \DomainException('Chaque portion doit être prête et avoir des réservations actives.');
                }
            }

            ksort($totaux, SORT_NUMERIC);
            $articles = $couts = [];
            $db = $this->em->getConnection();
            foreach ($totaux as $id => $quantite) {
                $articles[$id] = $this->em->find(ArticleStock::class, $id, LockMode::PESSIMISTIC_WRITE);
            }
            foreach ($totaux as $id => $quantite) {
                $article = $articles[$id];
                $solde = $this->stock->soldeEnMilliUnites($id, lectureVerrouillante: true);
                if ($solde < $quantite) {
                    throw new \DomainException('Stock insuffisant pour servir « '.$article->getNom().' ».');
                }
                $ids = $idsReservations[$id];
                $prioritaires = $db->fetchOne(
                    'SELECT COALESCE(SUM(quantite_reservee), 0.000) FROM reservation_stock
                     WHERE article_id = ? AND statut = ? AND id < ? AND id NOT IN (?) FOR UPDATE',
                    [$id, StatutReservationStock::ACTIVE->value, max($ids), $ids],
                    [ParameterType::INTEGER, ParameterType::STRING, ParameterType::INTEGER, ArrayParameterType::INTEGER],
                );
                if ($solde - DisponibiliteStock::convertirEnMilliUnites((string) $prioritaires) < $quantite) {
                    throw new \DomainException('Stock réservé en priorité pour « '.$article->getNom().' ».');
                }
                $couts[$id] = $article->getCoutMoyenPondere() ?? $this->coutHistorique($article);
            }

            $date ??= new \DateTimeImmutable();
            foreach ($portions as $portion) {
                $coutMatiere = '0';
                foreach ($parPortion[$portion->getId()] as $reservation) {
                    $article = $articles[$reservation->getArticle()->getId()];
                    $quantite = $reservation->getQuantiteReservee();
                    $cout = $couts[$article->getId()];
                    $coutMatiere = (string) $db->fetchOne(
                        'SELECT CAST(? AS DECIMAL(50,9)) + CAST(? AS DECIMAL(12,3)) * CAST(? AS DECIMAL(14,6))',
                        [$coutMatiere, $quantite, $cout],
                    );
                    $this->em->persist(new MouvementStock(
                        $article, $date, TypeMouvementStock::SORTIE_SERVICE, '-'.$quantite, $cout,
                        reservationStock: $reservation,
                    ));
                    $reservation->consommer();
                }
                $portion->marquerServie((string) $db->fetchOne(
                    'SELECT CAST(ROUND(CAST(? AS DECIMAL(50,9)), 6) AS DECIMAL(40,6))',
                    [$coutMatiere],
                ));
            }

            $ligne->marquerServie($date);
            $commande->marquerServieSiComplete();

            return true;
        });
    }

    private function coutHistorique(ArticleStock $article): string
    {
        $cout = $this->em->getConnection()->fetchOne(
            'SELECT CASE WHEN COUNT(*) = COUNT(cout_unitaire) AND SUM(variation_quantite * cout_unitaire) >= 0
                          THEN CAST(ROUND(CAST(SUM(variation_quantite * cout_unitaire) AS DECIMAL(50,18))
                                  / NULLIF(SUM(variation_quantite), 0), 6) AS DECIMAL(30,6))
                    END
             FROM mouvement_stock WHERE article_id = ? FOR UPDATE',
            [$article->getId()],
        );
        if (!is_string($cout) || !preg_match('/\A\d{1,8}\.\d{6}\z/', $cout)) {
            throw new \DomainException('Coût moyen inconnu ou hors limites pour « '.$article->getNom().' ».');
        }

        // Conserve le coût reconstitué pour que l'arrondi des sorties suivantes ne le fasse pas dériver.
        $article->actualiserCoutMoyenPondere($cout);

        return $cout;
    }

    private function verrouillerLigne(int $id): LigneCommande
    {
        return $this->em->find(LigneCommande::class, $id, LockMode::PESSIMISTIC_WRITE)
            ?? throw new \DomainException('Ligne de commande introuvable.');
    }
}
