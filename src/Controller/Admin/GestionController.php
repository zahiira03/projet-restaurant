<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class GestionController extends AbstractController
{
    public function __construct(protected readonly EntityManagerInterface $em)
    {
    }

    protected function tableau(string $titre, string $creation, array $colonnes, array $lignes): Response
    {
        return $this->render('admin/shared/tableau.html.twig', compact('titre', 'creation', 'colonnes', 'lignes'));
    }

    protected function saisir(Request $request, FormInterface $form, string $titre, string $retour, callable $enregistrer, ?string $unite = null): Response
    {
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $enregistrer($form)) {
            $this->addFlash('success', 'Enregistrement effectué.');

            return $this->redirectToRoute($retour, status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/shared/saisie.html.twig', compact('titre', 'form', 'retour', 'unite'));
    }
}
