<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\TableauDeBordGerant;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GERANT')]
final class TableauDeBordController extends AbstractController
{
    #[Route('/admin/tableau-de-bord', name: 'admin_tableau_de_bord', methods: ['GET'])]
    public function index(TableauDeBordGerant $tableau): Response
    {
        return $this->render('admin/tableau_de_bord.html.twig', [
            'titre' => 'Tableau de bord',
            'ventes' => $tableau->ventes(),
            'suggestions' => $tableau->suggestions(),
        ]);
    }
}
