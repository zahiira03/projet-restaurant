<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ArticleStock;
use App\Entity\LigneAchat;
use App\Entity\LigneInventaire;
use App\Entity\LigneRecette;
use App\Entity\MouvementStock;
use App\Entity\ReservationStock;
use App\Enum\TypeArticleStock;
use App\Form\IngredientType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/ingredients', name: 'admin_ingredients_')]
final class IngredientController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(): Response
    {
        $ingredients = $this->entityManager->getRepository(ArticleStock::class)
            ->findBy(['type' => TypeArticleStock::INGREDIENT], ['nom' => 'ASC', 'id' => 'ASC']);

        return $this->render('admin/ingredients/liste.html.twig', ['ingredients' => $ingredients]);
    }

    #[Route('/nouveau', name: 'nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request): Response
    {
        $form = $this->createForm(IngredientType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $ingredient = new ArticleStock($data['nom'], TypeArticleStock::INGREDIENT, $data['uniteReference']);
            $ingredient->definirSeuilReapprovisionnement($data['seuilReapprovisionnement']);
            $ingredient->definirCategorie($data['categorie']);
            $this->entityManager->persist($ingredient);
            $this->entityManager->flush();
            $this->addFlash('success', 'L’ingrédient a été ajouté.');

            return $this->redirectToRoute('admin_ingredients_liste', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/ingredients/saisie.html.twig', [
            'titre' => 'Ajouter un ingrédient',
            'form' => $form,
        ]);
    }

    #[Route('/{id}/modifier', name: 'modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function modifier(int $id, Request $request): Response
    {
        $ingredient = $this->entityManager->getRepository(ArticleStock::class)
            ->findOneBy(['id' => $id, 'type' => TypeArticleStock::INGREDIENT]);
        if ($ingredient === null) {
            throw $this->createNotFoundException('Ingrédient introuvable.');
        }

        $raison = $this->raisonVerrouillage($ingredient);
        $form = $this->createForm(IngredientType::class, [
            'nom' => $ingredient->getNom(),
            'categorie' => $ingredient->getCategorie(),
            'uniteReference' => $ingredient->getUniteReference(),
            'seuilReapprovisionnement' => $ingredient->getSeuilReapprovisionnement(),
        ], [
            'unite_verrouillee' => $raison === null ? null : $ingredient->getUniteReference(),
            'raison_verrouillage' => $raison,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $enregistre = $this->entityManager->wrapInTransaction(function () use ($ingredient, $data): bool {
                $this->entityManager->refresh($ingredient, LockMode::PESSIMISTIC_WRITE);
                if ($data['uniteReference'] !== null && $data['uniteReference'] !== $ingredient->getUniteReference()) {
                    if ($this->raisonVerrouillage($ingredient) !== null) {
                        return false;
                    }

                    $ingredient->changerUniteReference($data['uniteReference']);
                }

                $ingredient->renommer($data['nom']);
                $ingredient->definirCategorie($data['categorie']);
                $ingredient->definirSeuilReapprovisionnement($data['seuilReapprovisionnement']);

                return true;
            });

            if ($enregistre) {
                $this->addFlash('success', 'L’ingrédient a été modifié.');

                return $this->redirectToRoute('admin_ingredients_liste', status: Response::HTTP_SEE_OTHER);
            }

            $form->get('uniteReference')->addError(new FormError('Cette unité ne peut pas être modifiée. '.($this->raisonVerrouillage($ingredient) ?? '')));
        }

        return $this->render('admin/ingredients/saisie.html.twig', [
            'titre' => 'Modifier un ingrédient',
            'form' => $form,
        ]);
    }

    private function raisonVerrouillage(ArticleStock $ingredient): ?string
    {
        $usages = [
            [MouvementStock::class, 'article', 'Cet ingrédient a un historique de mouvements de stock.'],
            [LigneRecette::class, 'articleConsomme', 'Cet ingrédient est utilisé dans une recette.'],
            [LigneAchat::class, 'article', 'Cet ingrédient figure dans un achat.'],
            [LigneInventaire::class, 'article', 'Cet ingrédient figure dans un inventaire.'],
            [ReservationStock::class, 'article', 'Cet ingrédient figure dans une réservation de stock.'],
        ];

        foreach ($usages as [$classe, $association, $raison]) {
            if ($this->entityManager->getRepository($classe)->findOneBy([$association => $ingredient]) !== null) {
                return $raison;
            }
        }

        return $ingredient->getCoutMoyenPondere() === null ? null : 'Cet ingrédient a un coût moyen exprimé dans cette unité.';
    }
}
