<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Menu;
use App\Form\MenuType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/menus', name: 'admin_menus_')]
final class MenuController extends GestionController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(): Response
    {
        $lignes = [];
        foreach ($this->em->getRepository(Menu::class)->findBy([], ['nom' => 'ASC']) as $menu) {
            $composition = array_map(static fn ($ligne) => $ligne->getQuantite().' × '.$ligne->getPlat()->getNom(), $menu->getComposition());
            $lignes[] = [
                'cellules' => [$menu->getNom(), $menu->getPrixMenu().' DH', implode(', ', $composition), count($composition)],
                'url' => $this->generateUrl('admin_menus_modifier', ['id' => $menu->getId()]),
            ];
        }

        return $this->tableau('Menus fixes', 'admin_menus_nouveau', ['Nom', 'Prix', 'Composition', 'Plats distincts'], $lignes);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function fiche(Request $request, ?int $id = null): Response
    {
        $menu = $id === null ? null : $this->em->find(Menu::class, $id);
        if ($id !== null && $menu === null) {
            throw $this->createNotFoundException('Menu introuvable.');
        }

        $composition = array_map(static fn ($ligne) => ['plat' => $ligne->getPlat(), 'quantite' => $ligne->getQuantite()], $menu?->getComposition() ?? []);
        $form = $this->createForm(MenuType::class, [
            'nom' => $menu?->getNom(),
            'prix' => $menu?->getPrixMenu(),
            'composition' => $composition ?: [['quantite' => 1]],
        ]);

        return $this->saisir($request, $form, $menu === null ? 'Ajouter un menu' : 'Modifier le menu', 'admin_menus_liste',
            function (FormInterface $form) use ($menu): bool {
                $this->enregistrer($menu, $form->getData());

                return true;
            },
        );
    }

    private function enregistrer(?Menu $menu, array $data): void
    {
        $soumis = [];
        foreach ($data['composition'] as $ligne) {
            $soumis[$ligne['plat']->getId()] = $ligne;
        }

        if ($menu === null) {
            $premiere = array_shift($data['composition']);
            $menu = new Menu($data['nom'], $data['prix'], $premiere['plat'], (int) $premiere['quantite']);
            $this->em->persist($menu);
        } else {
            $menu->modifierCarte($data['nom'], $data['prix']);
        }

        foreach ($menu->getComposition() as $existante) {
            $id = $existante->getPlat()->getId();
            if (isset($soumis[$id])) {
                $existante->modifierQuantite((int) $soumis[$id]['quantite']);
                unset($soumis[$id]);
            } else {
                $menu->retirerPlat($existante);
            }
        }

        foreach ($soumis as $ligne) {
            $menu->ajouterPlat($ligne['plat'], (int) $ligne['quantite']);
        }

        $this->em->flush();
    }
}
