<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\StatutCuisine;
use App\Enum\TypeArticleStock;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

final class TableauDeBordGerant
{
    public function __construct(
        private readonly Connection $db,
        private readonly EntityManagerInterface $em,
        private readonly DisponibiliteStock $stock,
    ) {
    }

    public function ventes(): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT plat.nom, COUNT(*) AS portions,
                    CASE WHEN COUNT(p.cout_matiere_au_service) = COUNT(*)
                         THEN SUM(p.part_prix_facture - p.cout_matiere_au_service)
                    END AS marge
             FROM plat_commande p JOIN plat ON plat.id = p.plat_id
             WHERE p.statut_cuisine = ?
             GROUP BY plat.id, plat.nom
             ORDER BY portions DESC, plat.nom ASC, plat.id ASC',
            [StatutCuisine::SERVIE->value],
        );
    }

    public function suggestions(): array
    {
        return $this->db->transactional(function (): array {
            $articles = $this->em->createQuery(
                'SELECT a FROM App\Entity\ArticleStock a
                 WHERE a.type = :type AND a.seuilReapprovisionnement IS NOT NULL ORDER BY a.nom, a.id',
            )->setParameter('type', TypeArticleStock::INGREDIENT->value)->getResult();

            $suggestions = [];
            foreach ($articles as $article) {
                $seuil = DisponibiliteStock::convertirEnMilliUnites($article->getSeuilReapprovisionnement());
                $disponible = $this->stock->enMilliUnites($article->getId());
                if ($disponible < $seuil) {
                    $suggestions[] = [
                        'article' => $article,
                        'disponible' => self::formaterQuantite($disponible),
                        'seuil' => self::formaterQuantite($seuil),
                        'manquant' => self::formaterQuantite($seuil - $disponible),
                    ];
                }
            }

            return $suggestions;
        });
    }

    private static function formaterQuantite(int $milliUnites): string
    {
        $quantite = abs($milliUnites);
        $decimal = sprintf('%d.%03d', intdiv($quantite, 1000), $quantite % 1000);

        return ($milliUnites < 0 ? '-' : '').rtrim(rtrim($decimal, '0'), '.');
    }
}
