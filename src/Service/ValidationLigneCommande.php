<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Entity\Menu;
use App\Entity\Plat;
use App\Entity\Recette;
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

    /** Retourne false si la ligne est déjà validée ou reste en attente. */
    public function valider(int $ligneId): bool
    {
        $commandeId = $this->em->getConnection()->fetchOne(
            'SELECT commande_id FROM ligne_commande WHERE id = ?', [$ligneId],
        );
        if ($commandeId === false) {
            throw new \DomainException('Ligne de commande introuvable.');
        }

        return $this->em->wrapInTransaction(function () use ($ligneId, $commandeId): bool {
            // Le brouillon est verrouillé avant ses lignes, comme lors d'une modification en salle.
            $commande = $this->em->find(Commande::class, (int) $commandeId, LockMode::PESSIMISTIC_WRITE);
            $ligne = $this->em->find(LigneCommande::class, $ligneId, $commande?->getStatut() === StatutCommande::BROUILLON
                ? LockMode::PESSIMISTIC_WRITE : LockMode::NONE);
            if ($ligne === null) {
                throw new \DomainException('Ligne de commande introuvable.');
            }

            if ($ligne->getStatut() === StatutLigneCommande::VALIDEE) {
                return false;
            }

            if ($commande?->getStatut() !== StatutCommande::BROUILLON || !in_array($ligne->getStatut(), [StatutLigneCommande::BROUILLON, StatutLigneCommande::EN_ATTENTE_FABRICATION], true) || $ligne->getPlatsCommandes() !== []) {
                throw new \DomainException('La validation exige une commande en brouillon et une ligne en brouillon ou en attente, sans portion déjà enregistrée.');
            }

            $groupes = $this->composer($ligne->getPlat() ?? $ligne->getMenu());
            $totaux = $this->totaliser($groupes);
            [$recettes, $ids] = $this->contexteStock($totaux, $ligne->getStatut() === StatutLigneCommande::BROUILLON);

            // Même ordre de verrouillage que pour les réceptions et les fabrications.
            ksort($ids, SORT_NUMERIC);
            $articles = $disponibles = [];
            foreach ($ids as $articleId => $_) {
                $articles[$articleId] = $this->em->find(ArticleStock::class, $articleId, LockMode::PESSIMISTIC_WRITE);
            }
            foreach ($ids as $articleId => $_) {
                $disponibles[$articleId] = $this->stock->enMilliUnites($articleId, lectureVerrouillante: true);
            }

            $manques = $this->manques($totaux, $disponibles);
            if ($manques !== []) {
                if ($ligne->getStatut() === StatutLigneCommande::EN_ATTENTE_FABRICATION) {
                    return false;
                }
                if ($this->fabricable($manques, $totaux, $disponibles, $recettes)) {
                    $ligne->attendreFabrication();

                    return false;
                }

                throw new \DomainException($this->motifManque($manques, $recettes));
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

    private function fabricable(array $manques, array $totaux, array $disponibles, array $recettes): bool
    {
        $restants = $disponibles;
        foreach ($totaux as $id => $quantite) {
            $restants[$id] -= $quantite;
        }
        foreach ($manques as $id => $_) {
            $recette = $recettes[$id] ?? null;
            if ($recette === null || $recette->getLignes() === []) {
                return false;
            }

            $rendement = DisponibiliteStock::convertirEnMilliUnites($recette->getRendementPrevu());
            $lots = intdiv(-$restants[$id] - 1, $rendement) + 1;
            foreach ($recette->getLignes() as $composant) {
                $articleId = $composant->getArticleConsomme()->getId();
                $quantite = DisponibiliteStock::convertirEnMilliUnites($composant->getQuantite());
                if ($restants[$articleId] < 0 || intdiv($restants[$articleId], $quantite) < $lots) {
                    return false;
                }
                $restants[$articleId] -= $quantite * $lots;
            }
        }

        return true;
    }

    /** Aperçu sans réservation. La validation relit le stock sous verrou. */
    public function apercu(Plat|Menu $article, array &$cacheStock): array
    {
        try {
            $totaux = $this->totaliser($this->composer($article));
            [$recettes, $ids] = $this->contexteStock($totaux, true);
            $disponibles = [];
            foreach ($ids as $id => $_) {
                $disponibles[$id] = $cacheStock[$id] ??= $this->stock->enMilliUnites($id);
            }
            $manques = $this->manques($totaux, $disponibles);
            if ($manques === []) {
                return ['etat' => 'Disponible', 'raison' => null];
            }
            if ($this->fabricable($manques, $totaux, $disponibles, $recettes)) {
                return ['etat' => 'Disponible après fabrication', 'raison' => null];
            }

            return ['etat' => 'Indisponible', 'raison' => $this->motifManque($manques, $recettes)];
        } catch (\DomainException $e) {
            return ['etat' => 'Indisponible', 'raison' => $e->getMessage()];
        }
    }

    private function totaliser(array $groupes): array
    {
        $totaux = [];
        foreach ($groupes as [, $nombre, $besoins]) {
            foreach ($besoins as $articleId => $quantite) {
                $precedent = $totaux[$articleId] ?? 0;
                if ($quantite > intdiv(PHP_INT_MAX - $precedent, $nombre)) {
                    throw new \DomainException('Le besoin total dépasse la capacité de calcul du stock.');
                }
                $totaux[$articleId] = $precedent + $quantite * $nombre;
            }
        }

        return $totaux;
    }

    private function contexteStock(array $totaux, bool $inclureFabrication): array
    {
        $recettes = [];
        $ids = array_fill_keys(array_keys($totaux), true);
        if ($inclureFabrication) {
            foreach ($this->em->getRepository(Recette::class)->findBy(['articleProduit' => array_keys($totaux)]) as $recette) {
                $recettes[$recette->getArticleProduit()->getId()] = $recette;
                foreach ($recette->getLignes() as $composant) {
                    $ids[$composant->getArticleConsomme()->getId()] = true;
                }
            }
        }

        return [$recettes, $ids];
    }

    private function manques(array $totaux, array $disponibles): array
    {
        return array_filter($totaux, static fn (int $quantite, int $id): bool => $quantite > $disponibles[$id], ARRAY_FILTER_USE_BOTH);
    }

    private function motifManque(array $manques, array $recettes): string
    {
        foreach ($manques as $id => $_) {
            if (!isset($recettes[$id])) {
                return 'Stock disponible insuffisant pour « '.$this->em->find(ArticleStock::class, $id)->getNom().' ».';
            }
        }

        return 'Les composants disponibles ne couvrent pas la fabrication nécessaire.';
    }

    /** @return list<array{Plat, int, array<int, int>}> */
    private function composer(Plat|Menu $article): array
    {
        if ($article instanceof Plat) {
            return [[$article, 1, $this->besoins($article)]];
        }

        $composition = $article->getComposition();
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
