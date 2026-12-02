<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ArticleStock;
use App\Entity\Inventaire;
use App\Entity\LigneInventaire;
use App\Enum\StatutInventaire;
use App\Repository\LectureStock;
use App\Service\ValidationInventaire;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GERANT')]
#[Route('/admin/inventaires', name: 'admin_inventaires_')]
final class InventaireController extends AbstractController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(EntityManagerInterface $em): Response
    {
        return $this->render('admin/inventaires/liste.html.twig', [
            'titre' => 'Inventaires',
            'inventaires' => $em->getRepository(Inventaire::class)->findBy([], ['dateComptage' => 'DESC', 'id' => 'DESC']),
        ]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    #[Route('/{id}', name: 'fiche', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function fiche(Request $request, EntityManagerInterface $em, LectureStock $lecture, ValidationInventaire $validation, ?int $id = null): Response
    {
        $inventaire = $id === null ? null : ($em->find(Inventaire::class, $id) ?? throw $this->createNotFoundException());
        $lectureSeule = $inventaire?->getStatut() === StatutInventaire::VALIDE;
        $date = $inventaire?->getDateComptage() ?? new \DateTimeImmutable(date('Y-m-d H:i:00'));
        if ($request->isMethod('GET') && $id === null && $request->query->has('apercu')) {
            $apercu = $this->dateComptage($request->query->getString('apercu'));

            return $apercu === null
                ? $this->json(['erreur' => 'Date de comptage invalide.'], Response::HTTP_UNPROCESSABLE_ENTITY)
                : $this->json((object) $lecture->soldesAu($apercu));
        }
        $motif = $inventaire?->getMotif() ?? '';
        $articles = $lectureSeule ? [] : array_column($lecture->articles(), null, 'id');
        $saisies = $erreurs = $lignesExistantes = [];
        foreach ($inventaire?->getLignes() ?? [] as $ligne) {
            $articleId = $ligne->getArticle()->getId();
            $lignesExistantes[$articleId] = $ligne;
            $saisies[$articleId] = ['quantite' => $ligne->getQuantitePhysique(), 'observation' => $ligne->getObservation()];
        }

        if ($request->isMethod('POST')) {
            if ($lectureSeule || !$this->isCsrfTokenValid('comptage_'.$id, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $valider = $request->request->getString('action') === 'valider';
            if ($inventaire === null) {
                $valeurDate = $request->request->getString('date');
                $dateSaisie = $this->dateComptage($valeurDate);
                if ($dateSaisie === null) {
                    $erreurs[] = 'Saisissez une date de comptage valide, sans date future.';
                } else {
                    $date = $dateSaisie;
                }
            }
            $motif = trim($request->request->getString('motif'));
            if (mb_strlen($motif) > 255) {
                $erreurs[] = 'Le motif doit contenir au maximum 255 caractères.';
            }
            $saisies = $this->lireComptage($request->request->all('comptage'), $articles, $erreurs);
            if ($valider && ($saisies === [] || in_array(null, array_column($saisies, 'quantite'), true))) {
                $erreurs[] = 'Comptez tous les articles sélectionnés avant de valider.';
            }
            if ($erreurs === []) {
                try {
                    $inventaire = $this->enregistrer($em, $lecture, $inventaire, $date, $motif, $saisies, $valider ? $validation : null);
                    $this->addFlash('success', $valider ? 'Inventaire validé.' : 'Brouillon enregistré.');

                    return $this->redirectToRoute('admin_inventaires_fiche', ['id' => $inventaire->getId()], Response::HTTP_SEE_OTHER);
                } catch (\DomainException|RetryableException $e) {
                    $message = $e instanceof RetryableException ? 'Le stock est en cours de mise à jour. Réessayez.' : $e->getMessage();
                    $erreurs[] = $message;
                    if ($inventaire !== null && !$em->isOpen()) {
                        $this->addFlash('error', $message);

                        return $this->redirectToRoute('admin_inventaires_fiche', ['id' => $inventaire->getId()], Response::HTTP_SEE_OTHER);
                    }
                }
            }
        }

        $soldes = $lectureSeule ? [] : $lecture->soldesAu($date);
        foreach ($articles as $articleId => &$article) {
            $article['theorique'] = isset($lignesExistantes[$articleId])
                ? $lignesExistantes[$articleId]->getQuantiteTheorique() : ($soldes[$articleId] ?? '0.000');
        }
        unset($article);
        $titre = $id === null ? 'Nouvel inventaire' : 'Inventaire #'.$id;

        return $this->render('admin/inventaires/fiche.html.twig', compact(
            'titre', 'id', 'date', 'motif', 'erreurs', 'saisies', 'articles', 'lectureSeule', 'lignesExistantes',
        ));
    }

    private function dateComptage(string $valeur): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $valeur);

        return $date !== false && $date->format('Y-m-d\TH:i') === $valeur && $date <= new \DateTimeImmutable()
            ? $date : null;
    }

    private function lireComptage(array $comptage, array $articles, array &$erreurs): array
    {
        $saisies = [];
        foreach ($comptage as $id => $ligne) {
            if (!is_array($ligne) || ($ligne['selection'] ?? null) !== '1') {
                continue;
            }
            if (!isset($articles[$id])) {
                $erreurs[] = 'Un article sélectionné est introuvable.';
                continue;
            }
            $quantite = is_string($ligne['quantite'] ?? null) ? str_replace(',', '.', trim($ligne['quantite'])) : '';
            $observation = is_string($ligne['observation'] ?? null) ? trim($ligne['observation']) : '';
            if (($quantite !== '' && !LigneInventaire::quantiteValide($quantite)) || mb_strlen($observation) > 255) {
                $erreurs[] = $articles[$id]['nom'].' · Vérifiez la quantité positive ou nulle (trois décimales maximum) et la longueur de lʼobservation (255 caractères maximum).';
            }
            $saisies[$id] = ['quantite' => $quantite === '' ? null : $quantite, 'observation' => $observation === '' ? null : $observation];
        }

        return $saisies;
    }

    private function enregistrer(EntityManagerInterface $em, LectureStock $lecture, ?Inventaire $inventaire, \DateTimeImmutable $date, string $motif, array $saisies, ?ValidationInventaire $validation): Inventaire
    {
        return $em->wrapInTransaction(function () use ($em, $lecture, $inventaire, $date, $motif, $saisies, $validation): Inventaire {
            if ($inventaire !== null) {
                $em->refresh($inventaire, LockMode::PESSIMISTIC_WRITE);
            }
            $inventaire ??= new Inventaire($date, StatutInventaire::BROUILLON);
            $inventaire->modifierMotif($motif === '' ? null : $motif);
            $soldes = $lecture->soldesAu($date);
            foreach ($inventaire->getLignes() as $ligne) {
                $id = $ligne->getArticle()->getId();
                if (isset($saisies[$id])) {
                    $ligne->saisir($saisies[$id]['quantite'], $saisies[$id]['observation']);
                    unset($saisies[$id]);
                } else {
                    $inventaire->retirerLigne($ligne);
                }
            }
            foreach ($saisies as $id => $ligne) {
                $article = $em->find(ArticleStock::class, $id);
                $theorique = (string) ($soldes[$id] ?? '0.000');
                if ($article === null || !LigneInventaire::quantiteValide($theorique)) {
                    throw new \DomainException('Stock théorique non comptable pour lʼarticle sélectionné.');
                }
                $inventaire->ajouterLigne($article, $theorique, $ligne['quantite'], $ligne['observation']);
            }
            $em->persist($inventaire);
            if ($validation !== null) {
                $em->flush();
                $validation->valider($inventaire->getId());
            }

            return $inventaire;
        });
    }
}
