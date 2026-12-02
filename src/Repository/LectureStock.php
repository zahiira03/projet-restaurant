<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class LectureStock
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function articles(): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT a.id, a.nom, a.type, a.unite_reference AS unite, c.nom AS categorie,
                COALESCE(m.solde, 0) AS theorique, COALESCE(r.reserve, 0) AS reserve,
                COALESCE(m.solde, 0) - COALESCE(r.reserve, 0) AS disponible,
                CASE WHEN COALESCE(r.reserve, 0) > 0 AND COALESCE(m.solde, 0) < COALESCE(r.reserve, 0) THEN 'non_couvert'
                     WHEN COALESCE(m.solde, 0) <= COALESCE(r.reserve, 0) THEN 'rupture'
                     WHEN COALESCE(m.solde, 0) - COALESCE(r.reserve, 0) < a.seuil_reapprovisionnement THEN 'faible'
                     ELSE 'normal' END AS etat
            FROM article_stock a LEFT JOIN categorie_ingredient c ON c.id = a.categorie_id
            LEFT JOIN (SELECT article_id, SUM(variation_quantite) AS solde FROM mouvement_stock GROUP BY article_id) m ON m.article_id = a.id
            LEFT JOIN (SELECT article_id, SUM(quantite_reservee) AS reserve FROM reservation_stock WHERE statut = 'ACTIVE' GROUP BY article_id) r ON r.article_id = a.id
            ORDER BY a.nom, a.id",
        );
    }

    public function soldesAu(\DateTimeImmutable $date): array
    {
        return $this->db->fetchAllKeyValue(
            'SELECT article_id, SUM(variation_quantite) FROM mouvement_stock WHERE date <= ? GROUP BY article_id',
            [$date->format('Y-m-d H:i:s')],
        );
    }
}
