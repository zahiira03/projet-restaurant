<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\StatutReservationStock;
use Doctrine\DBAL\Connection;

final class DisponibiliteStock
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** Retourne le disponible en millièmes de l’unité de référence. */
    public function enMilliUnites(int $articleId, bool $lectureVerrouillante = false): int
    {
        // Une validation doit lire le solde courant après avoir obtenu le verrou sur l’article.
        $verrou = $lectureVerrouillante ? ' FOR UPDATE' : '';
        $stock = $this->db->fetchOne(
            'SELECT COALESCE(SUM(variation_quantite), 0.000) FROM mouvement_stock WHERE article_id = ?'.$verrou,
            [$articleId],
        );
        $reserve = $this->db->fetchOne(
            'SELECT COALESCE(SUM(quantite_reservee), 0.000) FROM reservation_stock WHERE article_id = ? AND statut = ?'.$verrou,
            [$articleId, StatutReservationStock::ACTIVE->value],
        );

        return (int) str_replace('.', '', (string) $stock) - (int) str_replace('.', '', (string) $reserve);
    }
}
