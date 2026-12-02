<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class ConnexionController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function connexion(AuthenticationUtils $auth): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_espace');
        }

        return $this->render('security/connexion.html.twig', [
            'titre' => 'Connexion',
            'email' => $auth->getLastUsername(),
            'echec' => $auth->getLastAuthenticationError() !== null,
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function deconnexion(): never
    {
        throw new \LogicException('La déconnexion est gérée par Symfony Security.');
    }

    #[Route('/', name: 'app_espace', methods: ['GET'])]
    public function espace(): Response
    {
        return $this->redirectToRoute(match (true) {
            $this->isGranted('ROLE_GERANT') => 'admin_ingredients_liste',
            $this->isGranted('ROLE_SERVEUR') => 'app_salle',
            $this->isGranted('ROLE_CUISINE') => 'app_cuisine',
            default => throw $this->createAccessDeniedException(),
        });
    }

    #[Route('/salle', name: 'app_salle', methods: ['GET'])]
    public function salle(): Response
    {
        return $this->render('security/espace.html.twig', ['titre' => 'Salle']);
    }

    #[Route('/cuisine', name: 'app_cuisine', methods: ['GET'])]
    public function cuisine(): Response
    {
        return $this->render('security/espace.html.twig', ['titre' => 'Cuisine']);
    }
}
