<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\CategorieIngredient;
use App\Entity\CategoriePlat;
use App\Entity\ArticleStock;
use App\Entity\Plat;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_GERANT')]
#[Route('/admin/categories/{type}', requirements: ['type' => 'plats|ingredients'])]
final class CategorieController extends GestionController
{
    #[Route('', name: 'admin_categories_liste', methods: ['GET'])]
    public function liste(string $type): Response
    {
        $article = $type === 'plats' ? Plat::class : ArticleStock::class;
        $comptages = $this->em->createQueryBuilder()->select('IDENTITY(a.categorie) AS categorie, COUNT(a.id) AS total')
            ->from($article, 'a')->where('a.categorie IS NOT NULL')->groupBy('a.categorie')->getQuery()->getArrayResult();

        return $this->render('admin/categories/index.html.twig', [
            'comptages' => array_column($comptages, 'total', 'categorie'),
            'titre' => $type === 'plats' ? 'Catégories de plats' : "Catégories d'ingrédients",
            'type' => $type,
            'categories' => $this->em->getRepository($this->classe($type))->findBy([], ['nom' => 'ASC']),
        ]);
    }

    #[Route('/nouvelle', name: 'admin_categories_nouvelle', methods: ['GET', 'POST'])]
    #[Route('/{id}/modifier', name: 'admin_categories_modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function fiche(Request $request, string $type, ?int $id = null): Response
    {
        $classe = $this->classe($type);
        $categorie = $id === null ? null : ($this->em->find($classe, $id) ?? throw $this->createNotFoundException());
        $form = $this->createFormBuilder(['nom' => $categorie?->getNom()], ['csrf_token_id' => 'categorie_'.$type.'_'.$id])
            ->add('nom', TextType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Length(max: 150)]])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $nom = $form->get('nom')->getData();
            $existante = $this->em->getRepository($classe)->findOneBy(['nom' => $nom]);
            if ($existante === null || $existante === $categorie) {
                if ($categorie === null) {
                    $this->em->persist(new $classe($nom));
                } else {
                    $categorie->renommer($nom);
                }

                try {
                    $this->em->flush();
                    $this->addFlash('success', 'Catégorie enregistrée.');

                    return $this->redirectToRoute('admin_categories_liste', ['type' => $type], Response::HTTP_SEE_OTHER);
                } catch (UniqueConstraintViolationException) {
                    // Le même nom a pu être enregistré entre la lecture et le flush.
                }
            }

            $form->get('nom')->addError(new FormError('Ce nom de catégorie est déjà utilisé.'));
        }

        return $this->render('admin/categories/index.html.twig', [
            'titre' => $categorie === null ? 'Ajouter une catégorie' : 'Renommer la catégorie',
            'type' => $type,
            'form' => $form,
        ]);
    }

    /** @return class-string<CategoriePlat|CategorieIngredient> */
    private function classe(string $type): string
    {
        return $type === 'plats' ? CategoriePlat::class : CategorieIngredient::class;
    }
}
