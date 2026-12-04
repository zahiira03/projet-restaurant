<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ArticleStock;
use App\Entity\LigneAchat;
use App\Entity\LigneInventaire;
use App\Entity\LigneRecette;
use App\Entity\MouvementStock;
use App\Entity\ReservationStock;
use App\Enum\Allergene;
use App\Enum\StatutAllergenes;
use App\Enum\TypeArticleStock;
use App\Form\IngredientType;
use App\OpenFoodFacts\OpenFoodFactsIndisponible;
use App\Service\SynchronisationAllergenes;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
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

        if ($form->isSubmitted() && $form->isValid() && !$this->signalerDoublonCodeBarre($form, null)) {
            $data = $form->getData();
            $ingredient = new ArticleStock($data['nom'], TypeArticleStock::INGREDIENT, $data['uniteReference']);
            $ingredient->definirSeuilReapprovisionnement($data['seuilReapprovisionnement']);
            $ingredient->definirCategorie($data['categorie']);
            $ingredient->rattacherCodeBarre($data['codeBarre']);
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
            'codeBarre' => $ingredient->getCodeBarre(),
        ], [
            'unite_verrouillee' => $raison === null ? null : $ingredient->getUniteReference(),
            'raison_verrouillage' => $raison,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && !$this->signalerDoublonCodeBarre($form, $ingredient)) {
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
                $ingredient->rattacherCodeBarre($data['codeBarre']);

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

    #[Route('/{id}/allergenes', name: 'allergenes', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function allergenes(int $id): Response
    {
        return $this->render('admin/ingredients/allergenes.html.twig', [
            'ingredient' => $this->ingredient($id),
            'allergenes' => Allergene::cases(),
        ]);
    }

    #[Route('/{id}/open-food-facts', name: 'open_food_facts', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function interrogerOpenFoodFacts(int $id, Request $request, SynchronisationAllergenes $synchronisation): Response
    {
        $this->verifierJeton($request, 'open_food_facts_'.$id);
        try {
            $statut = $synchronisation->synchroniser($this->ingredient($id)->getId());
            $this->addFlash($statut->estFiable() ? 'success' : 'warning', match ($statut) {
                StatutAllergenes::OPEN_FOOD_FACTS => 'Allergènes repris d’Open Food Facts.',
                StatutAllergenes::VALIDE_GERANT => 'Votre validation est conservée : Open Food Facts ne la remplace pas.',
                default => 'Fiche Open Food Facts lue, mais à vérifier : contrôlez la liste puis validez-la.',
            });
        } catch (OpenFoodFactsIndisponible) {
            $this->addFlash('error', 'Open Food Facts ne répond pas. Les allergènes n’ont pas changé ; réessayez plus tard ou validez la liste à la main.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_ingredients_allergenes', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/allergenes/valider', name: 'allergenes_valider', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function validerAllergenes(int $id, Request $request): Response
    {
        $this->verifierJeton($request, 'allergenes_'.$id);
        $choisis = [];
        foreach ($request->getPayload()->all('allergenes') as $valeur) {
            $allergene = is_string($valeur) ? Allergene::tryFrom($valeur) : null;
            if ($allergene === null) {
                throw new BadRequestHttpException('Allergène inconnu.');
            }
            $choisis[] = $allergene;
        }

        $ingredient = $this->ingredient($id);
        $this->entityManager->wrapInTransaction(function () use ($ingredient, $choisis): void {
            $this->entityManager->refresh($ingredient, LockMode::PESSIMISTIC_WRITE);
            $ingredient->validerAllergenesParGerant($choisis, new \DateTimeImmutable());
        });
        $this->addFlash('success', $choisis === [] ? 'Vous avez confirmé que cet ingrédient ne contient aucun allergène.' : 'La liste des allergènes est validée.');

        return $this->redirectToRoute('admin_ingredients_allergenes', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    private function ingredient(int $id): ArticleStock
    {
        return $this->entityManager->getRepository(ArticleStock::class)->findOneBy(['id' => $id, 'type' => TypeArticleStock::INGREDIENT])
            ?? throw $this->createNotFoundException('Ingrédient introuvable.');
    }

    private function verifierJeton(Request $request, string $intention): void
    {
        if (!$this->isCsrfTokenValid($intention, (string) $request->getPayload()->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
    }

    /** Un code-barres désigne un seul produit : deux ingrédients ne peuvent pas le partager. */
    private function signalerDoublonCodeBarre(FormInterface $form, ?ArticleStock $ingredient): bool
    {
        $code = trim((string) $form->get('codeBarre')->getData());
        if ($code === '') {
            return false;
        }

        $autre = $this->entityManager->getRepository(ArticleStock::class)->findOneBy(['codeBarre' => $code]);
        if ($autre === null || $autre === $ingredient) {
            return false;
        }

        $form->get('codeBarre')->addError(new FormError(sprintf('Ce code-barres est déjà rattaché à « %s ».', $autre->getNom())));

        return true;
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
