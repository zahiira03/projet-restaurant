<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\TableauDeBordGerant;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GERANT')]
final class TableauDeBordController extends AbstractController
{
    #[Route('/admin/tableau-de-bord', name: 'admin_tableau_de_bord', methods: ['GET'])]
    public function index(Request $request, TableauDeBordGerant $tableau): Response
    {
        $aujourdhui = new \DateTimeImmutable('today');
        $periode = $request->query->getString('periode', 'aujourdhui');
        $presets = [
            'aujourdhui' => $aujourdhui,
            'semaine' => $aujourdhui->modify('-6 days'),
            'mois' => $aujourdhui->modify('first day of this month'),
        ];
        $fin = $aujourdhui;
        $erreur = null;
        if ($periode === 'personnalisee') {
            $debut = $this->date($request->query->getString('debut'));
            $fin = $this->date($request->query->getString('fin'));
            if ($debut === null || $fin === null || $debut > $fin) {
                $erreur = 'Choisissez une période valide avec une date de fin égale ou postérieure au début.';
                $debut = $fin = $aujourdhui;
            }
        } else {
            $periode = isset($presets[$periode]) ? $periode : 'aujourdhui';
            $debut = $presets[$periode];
        }

        return $this->render('admin/dashboard/index.html.twig', [
            'titre' => 'Tableau de bord', 'periode' => $periode, 'debut' => $debut, 'fin' => $fin, 'erreur' => $erreur,
        ] + $tableau->consulter($debut, $fin->modify('+1 day')));
    }

    private function date(string $valeur): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);

        return $date !== false && $date->format('Y-m-d') === $valeur ? $date : null;
    }
}
