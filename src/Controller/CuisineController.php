<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Enum\StatutCommande;
use App\Enum\StatutCuisine;
use App\Enum\StatutLigneCommande;
use App\Service\ServiceLigneCommande;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_CUISINE')]
#[Route('/cuisine')]
final class CuisineController extends AbstractController
{
    #[Route('', name: 'app_cuisine', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        $commandes = $em->createQuery(
            'SELECT DISTINCT c FROM App\Entity\Commande c JOIN c.lignes l
             WHERE c.statut IN (:commandes) AND l.statut = :ligne ORDER BY c.dateCreation, c.id',
        )->setParameter('commandes', [StatutCommande::BROUILLON->value, StatutCommande::VALIDEE->value])
            ->setParameter('ligne', StatutLigneCommande::VALIDEE->value)->getResult();

        $colonnes = ['À préparer' => [], 'En préparation' => [], 'Prêtes' => []];
        foreach ($commandes as $commande) {
            $lignes = $this->lignesReservees($commande);
            $restantes = $aPreparer = $pretes = $total = 0;
            $plats = [];
            foreach ($lignes as $ligne) {
                $restantes += (int) ($ligne->getStatutCuisine() !== StatutCuisine::PRETE);
                $aPreparer += (int) ($ligne->getStatutCuisine() === StatutCuisine::A_PREPARER);
                foreach ($ligne->getPlatsCommandes() as $portion) {
                    ++$total;
                    $pretes += (int) ($portion->getStatutCuisine() === StatutCuisine::PRETE);
                    $nom = $portion->getNomPlatCommande();
                    $plats[$nom] = ($plats[$nom] ?? 0) + 1;
                }
            }
            $colonne = match (true) {
                $restantes === 0 => 'Prêtes',
                $aPreparer === count($lignes) => 'À préparer',
                default => 'En préparation',
            };
            $colonnes[$colonne][] = compact('commande', 'plats', 'pretes', 'total');
        }

        return $this->render($request->query->getBoolean('fragment') ? 'cuisine/_kanban.html.twig' : 'cuisine/index.html.twig', ['titre' => 'Cuisine', 'colonnes' => $colonnes]);
    }

    #[Route('/commandes/{id<\d+>}', name: 'app_cuisine_commande', methods: ['GET'])]
    public function commande(int $id, EntityManagerInterface $em): Response
    {
        $commande = $this->chargerCommande($id, $em);
        $lignes = $this->lignesReservees($commande);
        $total = $pretes = $aConfirmer = 0;
        foreach ($lignes as $ligne) {
            $aConfirmer += (int) ($ligne->getStatutCuisine() !== StatutCuisine::PRETE);
            foreach ($ligne->getPlatsCommandes() as $portion) {
                ++$total;
                $pretes += (int) ($portion->getStatutCuisine() === StatutCuisine::PRETE);
            }
        }

        return $this->render('cuisine/commande.html.twig', [
            'titre' => 'Table '.$commande->getNumeroTable(),
            'commande' => $commande,
            'lignes' => $lignes,
            'total' => $total,
            'pretes' => $pretes,
            'aConfirmer' => $aConfirmer,
        ]);
    }

    #[Route('/commandes/{id<\d+>}/{action<demarrer|confirmer>}', name: 'app_cuisine_action', methods: ['POST'])]
    public function action(int $id, string $action, Request $request, EntityManagerInterface $em, ServiceLigneCommande $service): Response
    {
        $this->verifierJeton($request, 'cuisine_'.$action.'_'.$id);
        $lignes = $this->lignesReservees($this->chargerCommande($id, $em));
        $ids = array_map(static fn (LigneCommande $ligne): int => $ligne->getId(), $lignes);

        return $this->executer($id, fn () => match ($action) {
            'demarrer' => $service->commencerPreparation($ids),
            'confirmer' => $service->confirmerLignesCuisine($ids),
        });
    }

    #[Route('/commandes/{id<\d+>}/lignes/{ligneId<\d+>}/portions/{portionId<\d+>}/prete', name: 'app_cuisine_portion_prete', methods: ['POST'])]
    public function portionPrete(int $id, int $ligneId, int $portionId, Request $request, EntityManagerInterface $em, ServiceLigneCommande $service): Response
    {
        $this->verifierJeton($request, 'cuisine_portion_'.$id.'_'.$ligneId.'_'.$portionId);
        $commande = $this->chargerCommande($id, $em);
        $ligne = $em->find(LigneCommande::class, $ligneId);
        if ($ligne === null || $ligne->getCommande()->getId() !== $commande->getId()) {
            throw $this->createNotFoundException();
        }

        return $this->executer($id, fn () => $service->marquerPortionPrete($ligneId, $portionId));
    }

    private function chargerCommande(int $id, EntityManagerInterface $em): Commande
    {
        $commande = $em->find(Commande::class, $id);
        if ($commande === null || $commande->getStatut() === StatutCommande::ANNULEE) {
            throw $this->createNotFoundException();
        }

        return $commande;
    }

    /** @return list<LigneCommande> */
    private function lignesReservees(Commande $commande): array
    {
        return array_values(array_filter($commande->getLignes(), static fn (LigneCommande $ligne): bool =>
            $ligne->getStatut() === StatutLigneCommande::VALIDEE));
    }

    private function verifierJeton(Request $request, string $jeton): void
    {
        if (!$this->isCsrfTokenValid($jeton, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    private function executer(int $id, callable $action): Response
    {
        try {
            $action();
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (RetryableException) {
            $this->addFlash('error', 'La commande est en cours de mise à jour. Réessayez.');
        }

        return $this->redirectToRoute('app_cuisine_commande', ['id' => $id], Response::HTTP_SEE_OTHER);
    }
}
