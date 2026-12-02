<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\MouvementStock;
use App\Repository\LectureStock;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GERANT')]
#[Route('/admin/stock', name: 'admin_stock_')]
final class StockController extends AbstractController
{
    #[Route('', name: 'liste', methods: ['GET'])]
    public function liste(LectureStock $lecture): Response
    {
        return $this->render('admin/stock/liste.html.twig', ['titre' => 'État du stock', 'articles' => $lecture->articles()]);
    }

    #[Route('/{id}/mouvements', name: 'mouvements', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function mouvements(int $id, LectureStock $lecture, EntityManagerInterface $em): Response
    {
        foreach ($lecture->articles() as $article) {
            if ((int) $article['id'] === $id) {
                $mouvements = $em->getRepository(MouvementStock::class)->findBy(['article' => $id], ['date' => 'DESC', 'id' => 'DESC']);

                return $this->render('admin/stock/mouvements.html.twig', [
                    'titre' => $article['nom'], 'article' => $article, 'mouvements' => $mouvements,
                ]);
            }
        }

        throw $this->createNotFoundException();
    }
}
