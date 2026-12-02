<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Entity\Plat;
use App\Entity\ReservationStock;
use App\Enum\StatutCommande;
use App\Enum\StatutLigneCommande;
use App\Enum\StatutReservationStock;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ValidationLigneCommande
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DisponibiliteStock $stock,
        private readonly RepartitionPrixFacture $prix,
    ) {
    }

    /** Retourne false si la ligne est déjà validée. */
    public function valider(int $ligneId): bool
    {
        return $this->em->wrapInTransaction(function () use ($ligneId): bool {
            $ligne = $this->em->find(LigneCommande::class, $ligneId, LockMode::PESSIMISTIC_WRITE);
            if ($ligne === null) {
                throw new \DomainException('Ligne de commande introuvable.');
            }

            if ($ligne->getStatut() === StatutLigneCommande::VALIDEE) {
                return false;
            }

            $commande = $this->em->find(Commande::class, $ligne->getCommande()->getId(), LockMode::PESSIMISTIC_WRITE);
            if ($commande->getStatut() !== StatutCommande::BROUILLON || $ligne->getStatut() !== StatutLigneCommande::BROUILLON || $ligne->getPlatsCommandes() !== []) {
                throw new \DomainException('La validation exige une ligne et une commande en brouillon, sans portion déjà enregistrée.');
            }

            $groupes = $this->composer($ligne);
            $totaux = [];
            foreach ($groupes as [$plat, $nombre, $besoins]) {
                foreach ($besoins as $articleId => $quantite) {
                    $precedent = $totaux[$articleId] ?? 0;
                    if ($quantite > intdiv(PHP_INT_MAX - $precedent, $nombre)) {
                        throw new \DomainException('Le besoin total dépasse la capacité de calcul du stock.');
                    }

                    $totaux[$articleId] = $precedent + $quantite * $nombre;
                }
            }

            // Même ordre de verrouillage que pour les réceptions d’achat.
            ksort($totaux, SORT_NUMERIC);
            $articles = [];
            foreach ($totaux as $articleId => $quantite) {
                $article = $this->em->find(ArticleStock::class, $articleId, LockMode::PESSIMISTIC_WRITE);
                $articles[$articleId] = $article;
                if ($this->stock->enMilliUnites($articleId, lectureVerrouillante: true) < $quantite) {
                    throw new \DomainException('Stock disponible insuffisant pour « '.$article->getNom().' ».');
                }
            }

            $portions = $besoinsParPortion = [];
            foreach ($groupes as [$plat, $nombre, $besoins]) {
                for ($i = 0; $i < $nombre; ++$i) {
                    $portions[] = $plat;
                    $besoinsParPortion[] = $besoins;
                }
            }

            $parts = $this->prix->repartir($ligne->getPrixFacture(), $portions);
            foreach ($portions as $index => $plat) {
                $portion = $ligne->ajouterPortion($plat, $parts[$index]);
                foreach ($besoinsParPortion[$index] as $articleId => $quantite) {
                    $this->em->persist(new ReservationStock(
                        $portion, $articles[$articleId],
                        sprintf('%d.%03d', intdiv($quantite, 1000), $quantite % 1000),
                        StatutReservationStock::ACTIVE,
                    ));
                }
            }

            $ligne->marquerValidee();
            foreach ($commande->getLignes() as $autreLigne) {
                if ($autreLigne->getStatut() !== StatutLigneCommande::VALIDEE) {
                    return true;
                }
            }
            $commande->marquerValidee();

            return true;
        });
    }

    /** @return list<array{Plat, int, array<int, int>}> */
    private function composer(LigneCommande $ligne): array
    {
        if (($plat = $ligne->getPlat()) !== null) {
            return [[$plat, 1, $this->besoins($plat)]];
        }

        $composition = $ligne->getMenu()->getComposition();
        if ($composition === []) {
            throw new \DomainException('Une formule doit contenir au moins un plat.');
        }

        usort($composition, static fn ($a, $b): int => $a->getId() <=> $b->getId());

        return array_map(function ($element): array {
            $plat = $element->getPlat();

            return [$plat, $element->getQuantite(), $this->besoins($plat)];
        }, $composition);
    }

    /** @return array<int, int> */
    private function besoins(Plat $plat): array
    {
        $lignes = $plat->getRecette()->getLignes();
        if ($lignes === []) {
            throw new \DomainException('Le plat « '.$plat->getNom().' » doit avoir au moins un composant.');
        }

        $besoins = [];
        foreach ($lignes as $ligne) {
            $articleId = $ligne->getArticleConsomme()->getId();
            [$unites, $fraction] = explode('.', $ligne->getQuantite(), 2) + ['', ''];
            $quantite = (int) ($unites.str_pad($fraction, 3, '0'));
            $besoins[$articleId] = ($besoins[$articleId] ?? 0) + $quantite;
        }

        if (max($besoins) > 999_999_999_999) {
            throw new \DomainException('Le besoin d’une portion dépasse la capacité d’une réservation.');
        }

        return $besoins;
    }
}
