<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Fournisseur;
use App\Form\FournisseurType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/fournisseurs', name: 'admin_fournisseurs_')]
final class FournisseurController extends GestionController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(): Response
    {
        $lignes = [];
        foreach ($this->em->getRepository(Fournisseur::class)->findBy([], ['nom' => 'ASC']) as $fournisseur) {
            $lignes[] = [
                'cellules' => [$fournisseur->getNom(), $fournisseur->getContact(), $fournisseur->getContact() ? 'Renseigné' : 'À renseigner'],
                'url' => $this->generateUrl('admin_fournisseurs_modifier', ['id' => $fournisseur->getId()]),
            ];
        }

        return $this->tableau('Fournisseurs', 'admin_fournisseurs_nouveau', ['Nom', 'Contact', 'Coordonnées'], $lignes);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function fiche(Request $request, ?int $id = null): Response
    {
        $fournisseur = $id === null ? null : $this->em->find(Fournisseur::class, $id);
        if ($id !== null && $fournisseur === null) {
            throw $this->createNotFoundException('Fournisseur introuvable.');
        }

        $form = $this->createForm(FournisseurType::class, ['nom' => $fournisseur?->getNom(), 'contact' => $fournisseur?->getContact()]);

        return $this->saisir($request, $form, $fournisseur === null ? 'Ajouter un fournisseur' : 'Modifier le fournisseur', 'admin_fournisseurs_liste',
            function (FormInterface $form) use ($fournisseur): bool {
                $data = $form->getData();
                if ($fournisseur === null) {
                    $this->em->persist(new Fournisseur($data['nom'], $data['contact']));
                } else {
                    $fournisseur->modifierCoordonnees($data['nom'], $data['contact']);
                }

                $this->em->flush();

                return true;
            },
        );
    }
}
