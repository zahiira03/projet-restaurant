<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Plat;
use App\Entity\Recette;
use App\Form\PlatType;
use App\Service\AllergenesCarte;
use App\Service\EditionRecette;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/plats', name: 'admin_plats_')]
final class PlatController extends GestionController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(AllergenesCarte $allergenesCarte): Response
    {
        $lignes = [];
        foreach ($this->em->getRepository(Plat::class)->findBy([], ['nom' => 'ASC']) as $plat) {
            $allergenes = $allergenesCarte->pourPlat($plat);
            $lignes[] = [
                'cellules' => [
                    $plat->getNom(),
                    $plat->getPrixCarte().' DH',
                    $plat->getCategorie()?->getNom() ?? 'Sans catégorie',
                    implode(', ', $allergenes->libelles()) ?: ($allergenes->estComplet() ? 'Aucun' : '—'),
                    $allergenes->estComplet() ? 'Complète' : 'À vérifier : '.implode(', ', $allergenes->ingredientsAVerifier),
                ],
                'url' => $this->generateUrl('admin_plats_modifier', ['id' => $plat->getId()]),
            ];
        }

        return $this->tableau('Plats', 'admin_plats_nouveau', ['Nom', 'Prix', 'Catégorie', 'Allergènes', 'Information allergènes'], $lignes);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function fiche(Request $request, EditionRecette $edition, ?int $id = null): Response
    {
        $plat = $id === null ? null : $this->em->find(Plat::class, $id);
        if ($id !== null && $plat === null) {
            throw $this->createNotFoundException('Plat introuvable.');
        }

        $recette = $plat?->getRecette() ?? new Recette();
        $form = $this->createForm(PlatType::class, [
            'nom' => $plat?->getNom(),
            'categorie' => $plat?->getCategorie(),
            'prix' => $plat?->getPrixCarte(),
            'composants' => $edition->composants($recette) ?: [[]],
        ]);

        return $this->saisir($request, $form, $plat === null ? 'Ajouter un plat' : 'Modifier le plat', 'admin_plats_liste',
            function (FormInterface $form) use ($plat, $recette, $edition): bool {
                $data = $form->getData();
                $edition->appliquerComposants($recette, $data['composants']);
                if ($plat === null) {
                    $plat = new Plat($data['nom'], $data['prix'], $recette);
                    $this->em->persist($plat);
                } else {
                    $plat->modifierCarte($data['nom'], $data['prix']);
                }

                $plat->definirCategorie($data['categorie']);
                $this->em->flush();

                return true;
            },
        );
    }
}
