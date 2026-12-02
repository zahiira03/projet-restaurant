<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Entity\Menu;
use App\Entity\Plat;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PriseCommandeSalle
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ValidationLigneCommande $validation,
    ) {
    }

    public function ajouter(int $id, Utilisateur $serveur, Plat|Menu $article): void
    {
        $refus = $this->em->wrapInTransaction(function () use ($id, $serveur, $article): ?string {
            $commande = $this->brouillon($id, $serveur);
            $cacheStock = [];
            $apercu = $this->validation->apercu($article, $cacheStock);
            if ($apercu['raison'] !== null) {
                return $apercu['raison'];
            }

            if ($article instanceof Plat) {
                $commande->ajouterLigne($article->getPrixCarte(), plat: $article);
            } else {
                $commande->ajouterLigne($article->getPrixMenu(), menu: $article);
            }

            return null;
        });
        if ($refus !== null) {
            throw new \DomainException($refus);
        }
    }

    public function retirer(int $id, int $ligneId, Utilisateur $serveur): void
    {
        $this->em->wrapInTransaction(function () use ($id, $ligneId, $serveur): void {
            $commande = $this->brouillon($id, $serveur);
            $ligne = $this->em->find(LigneCommande::class, $ligneId);
            if ($ligne === null || $ligne->getCommande()->getId() !== $id) {
                throw new NotFoundHttpException('Ligne de commande introuvable.');
            }

            $commande->retirerLigne($ligne);
        });
    }

    public function valider(int $id, Utilisateur $serveur): void
    {
        $this->em->wrapInTransaction(function () use ($id, $serveur): void {
            $commande = $this->brouillon($id, $serveur);
            if ($commande->getLignes() === []) {
                throw new \DomainException('Ajoutez au moins une ligne avant de valider la commande.');
            }

            foreach ($commande->getLignes() as $ligne) {
                $this->validation->valider($ligne->getId());
            }
        });
    }

    private function brouillon(int $id, Utilisateur $serveur): Commande
    {
        $commande = $this->em->find(Commande::class, $id, LockMode::PESSIMISTIC_WRITE)
            ?? throw new NotFoundHttpException('Commande introuvable.');
        if ($commande->getStatut() !== StatutCommande::BROUILLON || $commande->getSaisiePar()->getId() !== $serveur->getId()) {
            throw new AccessDeniedHttpException('Seul l’auteur peut modifier ou valider son brouillon.');
        }

        return $commande;
    }
}
