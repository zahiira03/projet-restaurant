<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Achat;
use App\Enum\StatutAchat;
use App\Form\AchatType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/achats', name: 'admin_achats_')]
final class AchatController extends GestionController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(): Response
    {
        $lignes = [];
        foreach ($this->em->getRepository(Achat::class)->findBy([], ['dateAchat' => 'DESC', 'id' => 'DESC']) as $achat) {
            $lignes[] = [
                'cellules' => [$achat->getFournisseur()->getNom(), $achat->getDateAchat()->format('d/m/Y'), $achat->getStatut()->libelle()],
                'url' => $this->generateUrl('admin_achats_detail', ['id' => $achat->getId()]),
                'action' => 'Voir le détail',
                'statut' => $achat->getStatut()->value,
            ];
        }

        return $this->tableau('Achats', 'admin_achats_nouveau', ['Fournisseur', 'Date', 'Statut'], $lignes);
    }

    #[Route('/{id}', name: 'detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(int $id): Response
    {
        $achat = $this->em->find(Achat::class, $id);
        if ($achat === null) {
            throw $this->createNotFoundException('Achat introuvable.');
        }

        return $this->render('admin/achats/detail.html.twig', ['titre' => 'Achat n° '.$id, 'achat' => $achat]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        $form = $this->createForm(AchatType::class, ['date' => new \DateTimeImmutable('today'), 'lignes' => [[]]]);

        return $this->saisir($request, $form, 'Saisir un achat', 'admin_achats_liste',
            function (FormInterface $form): bool {
                $data = $form->getData();
                $achat = new Achat($data['fournisseur'], $data['date'], StatutAchat::BROUILLON);
                foreach ($data['lignes'] as $ligne) {
                    $achat->ajouterLigne($ligne['article'], $ligne['quantite'], $ligne['unite'], $ligne['montant']);
                }

                $this->em->persist($achat);
                $this->em->flush();

                return true;
            },
        );
    }
}
