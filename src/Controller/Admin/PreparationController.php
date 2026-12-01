<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ArticleStock;
use App\Entity\Recette;
use App\Enum\TypeArticleStock;
use App\Form\PreparationType;
use App\Service\EditionRecette;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/preparations', name: 'admin_preparations_')]
final class PreparationController extends GestionController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(): Response
    {
        $lignes = [];
        foreach ($this->em->getRepository(ArticleStock::class)->findBy(['type' => TypeArticleStock::PREPARATION], ['nom' => 'ASC']) as $article) {
            $rendement = $this->em->getRepository(Recette::class)->findOneBy(['articleProduit' => $article])?->getRendementPrevu();
            $lignes[] = [
                'cellules' => [$article->getNom(), $article->getUniteReference()->value, $rendement ?? 'À renseigner'],
                'url' => $this->generateUrl('admin_preparations_modifier', ['id' => $article->getId()]),
            ];
        }

        return $this->tableau('Préparations', 'admin_preparations_nouveau', ['Nom', 'Unité de référence', 'Rendement prévu'], $lignes);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function fiche(Request $request, EditionRecette $edition, ?int $id = null): Response
    {
        $article = $id === null ? null : $this->em->getRepository(ArticleStock::class)
            ->findOneBy(['id' => $id, 'type' => TypeArticleStock::PREPARATION]);
        if ($id !== null && $article === null) {
            throw $this->createNotFoundException('Préparation introuvable.');
        }

        $recette = $article === null ? null : $this->em->getRepository(Recette::class)->findOneBy(['articleProduit' => $article]);
        $form = $this->createForm(PreparationType::class, [
            'nom' => $article?->getNom(),
            'rendement' => $recette?->getRendementPrevu(),
            'composants' => $recette === null ? [[]] : ($edition->composants($recette) ?: [[]]),
        ], ['creation' => $article === null]);

        return $this->saisir($request, $form, $article === null ? 'Ajouter une préparation' : 'Modifier la préparation', 'admin_preparations_liste',
            fn (FormInterface $form): bool => $this->enregistrer($form, $edition, $article, $recette),
            $article?->getUniteReference()->value,
        );
    }

    private function enregistrer(FormInterface $form, EditionRecette $edition, ?ArticleStock $article, ?Recette $recette): bool
    {
        $data = $form->getData();

        return $this->em->wrapInTransaction(function () use ($form, $edition, $article, $recette, $data): bool {
            if ($article !== null) {
                $index = $edition->premierComposantCyclique($article, $data['composants']);
                if ($index !== null) {
                    $form->get('composants')->get((string) $index)->get('article')
                        ->addError(new FormError('Ce composant créerait un cycle entre préparations.'));

                    return false;
                }

                $article->renommer($data['nom']);
            } else {
                $article = new ArticleStock($data['nom'], TypeArticleStock::PREPARATION, $data['uniteReference']);
                $this->em->persist($article);
            }

            if ($recette === null) {
                $recette = new Recette($article, $data['rendement']);
                $this->em->persist($recette);
            } else {
                $recette->modifierRendement($data['rendement']);
            }

            $edition->appliquerComposants($recette, $data['composants']);

            return true;
        });
    }
}
