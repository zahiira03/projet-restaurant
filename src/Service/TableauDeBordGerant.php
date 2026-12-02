<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Entity\Plat;
use App\Enum\TypeArticleStock;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

final class TableauDeBordGerant
{
    private const VENTES = "
        FROM plat_commande p
        JOIN ligne_commande l ON l.id = p.ligne_commande_id
        JOIN plat ON plat.id = p.plat_id
        LEFT JOIN categorie_plat categorie ON categorie.id = plat.categorie_id
        WHERE p.statut_cuisine = 'SERVIE' AND l.date_service >= :debut AND l.date_service < :fin";

    private const MONTANTS = "
        COALESCE(SUM(p.part_prix_facture), 0) AS ca,
        CASE WHEN COUNT(p.cout_matiere_au_service) = COUNT(*)
             THEN COALESCE(SUM(p.cout_matiere_au_service), 0) END AS cout,
        CASE WHEN COUNT(p.cout_matiere_au_service) = COUNT(*)
             THEN COALESCE(SUM(p.part_prix_facture - p.cout_matiere_au_service), 0) END AS marge";

    public function __construct(
        private readonly Connection $db,
        private readonly EntityManagerInterface $em,
        private readonly DisponibiliteStock $stock,
        private readonly ValidationLigneCommande $validation,
    ) {
    }

    public function consulter(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $periode = ['debut' => $debut->format('Y-m-d H:i:s'), 'fin' => $fin->format('Y-m-d H:i:s')];
        $bilan = $this->db->fetchAssociative('SELECT COUNT(*) AS portions, '.self::MONTANTS.self::VENTES, $periode);
        $ventes = $this->db->fetchAllAssociative(
            "SELECT plat.nom, COALESCE(categorie.nom, 'Sans catégorie') AS categorie, COUNT(*) AS portions, "
            .self::MONTANTS.self::VENTES.'
            GROUP BY plat.id, plat.nom, categorie.nom ORDER BY portions DESC, plat.nom, plat.id',
            $periode,
        );
        $courbes = $this->db->fetchAllAssociative(
            'SELECT DATE(l.date_service) AS jour, '.self::MONTANTS.self::VENTES.' GROUP BY jour ORDER BY jour',
            $periode,
        );
        $categories = $this->db->fetchAllAssociative(
            "SELECT COALESCE(categorie.nom, 'Sans catégorie') AS nom, SUM(p.part_prix_facture) AS ca"
            .self::VENTES.' GROUP BY categorie.id, categorie.nom ORDER BY ca DESC, nom',
            $periode,
        );

        $commandes = $this->db->fetchAssociative(
            "SELECT COUNT(*) AS nombre, AVG(t.ca) AS ticket
             FROM (
                 SELECT c.id, SUM(p.part_prix_facture) AS ca
                 FROM commande c JOIN ligne_commande l ON l.commande_id = c.id
                 JOIN plat_commande p ON p.ligne_commande_id = l.id AND p.statut_cuisine = 'SERVIE'
                 WHERE c.statut = 'SERVIE'
                 GROUP BY c.id HAVING MAX(l.date_service) >= :debut AND MAX(l.date_service) < :fin
             ) t",
            $periode,
        );
        $service = $this->serviceActuel();
        $stocks = $this->etatStocks();
        $achats = $this->achats($periode);

        return compact('bilan', 'ventes', 'courbes', 'categories', 'commandes', 'service', 'stocks', 'achats');
    }

    private function serviceActuel(): array
    {
        return $this->db->fetchAssociative(
            "SELECT
                COUNT(CASE WHEN statut = 'BROUILLON' AND (reservees = 0 OR pretes = reservees) THEN 1 END) AS brouillons,
                COUNT(CASE WHEN reservees > 0 AND a_preparer = reservees THEN 1 END) AS a_preparer,
                COUNT(CASE WHEN reservees > 0 AND a_preparer < reservees AND pretes < reservees THEN 1 END) AS en_preparation,
                COUNT(CASE WHEN statut = 'VALIDEE' AND reservees > 0 AND pretes = reservees THEN 1 END) AS pretes,
                COUNT(CASE WHEN statut = 'VALIDEE' OR reservees > 0 THEN 1 END) AS en_cours
             FROM (
                SELECT c.id, c.statut,
                    COUNT(CASE WHEN l.statut = 'VALIDEE' THEN 1 END) AS reservees,
                    COUNT(CASE WHEN l.statut = 'VALIDEE' AND l.statut_cuisine = 'A_PREPARER' THEN 1 END) AS a_preparer,
                    COUNT(CASE WHEN l.statut = 'VALIDEE' AND l.statut_cuisine = 'PRETE' THEN 1 END) AS pretes
                FROM commande c LEFT JOIN ligne_commande l ON l.commande_id = c.id
                WHERE c.statut IN ('BROUILLON', 'VALIDEE')
                GROUP BY c.id, c.statut
             ) suivi",
        );
    }

    private function achats(array $periode): array
    {
        return [
            'montant' => $this->db->fetchOne(
                "SELECT COALESCE(SUM(l.montant_achat), 0)
                 FROM achat a JOIN ligne_achat l ON l.achat_id = a.id
                 WHERE a.statut = 'RECEPTIONNE' AND a.date_reception >= :debut AND a.date_reception < :fin",
                $periode,
            ),
            'attente' => $this->db->fetchOne("SELECT COUNT(*) FROM achat WHERE statut IN ('BROUILLON', 'COMMANDE')"),
            'receptions' => $this->db->fetchAllAssociative(
                "SELECT a.id, f.nom, a.date_reception, SUM(l.montant_achat) AS montant
                 FROM achat a JOIN fournisseur f ON f.id = a.fournisseur_id JOIN ligne_achat l ON l.achat_id = a.id
                 WHERE a.statut = 'RECEPTIONNE' AND a.date_reception >= :debut AND a.date_reception < :fin
                 GROUP BY a.id, f.nom, a.date_reception ORDER BY a.date_reception DESC, a.id DESC LIMIT 4",
                $periode,
            ),
        ];
    }

    private function etatStocks(): array
    {
        return $this->db->transactional(function (): array {
            $articles = $this->em->getRepository(ArticleStock::class)->findBy(['type' => TypeArticleStock::INGREDIENT], ['nom' => 'ASC', 'id' => 'ASC']);
            $suggestions = $cacheStock = [];
            $ruptures = $sousSeuil = $indisponibles = 0;
            foreach ($articles as $article) {
                $disponible = $cacheStock[$article->getId()] = $this->stock->enMilliUnites($article->getId());
                $ruptures += (int) ($disponible <= 0);
                $seuilBrut = $article->getSeuilReapprovisionnement();
                if ($seuilBrut === null) {
                    continue;
                }
                $seuil = DisponibiliteStock::convertirEnMilliUnites($seuilBrut);
                if ($disponible < $seuil) {
                    ++$sousSeuil;
                    $suggestions[] = [
                        'article' => $article,
                        'disponible' => self::formaterQuantite($disponible),
                        'seuil' => self::formaterQuantite($seuil),
                        'manquant' => self::formaterQuantite($seuil - $disponible),
                        'rupture' => $disponible <= 0,
                        'niveau' => $seuil > 0 ? max(0, min(100, (int) round(100 * $disponible / $seuil))) : 0,
                    ];
                }
            }
            usort($suggestions, static fn (array $a, array $b): int => $b['rupture'] <=> $a['rupture']);
            foreach ($this->em->getRepository(Plat::class)->findAll() as $plat) {
                $indisponibles += (int) ($this->validation->apercu($plat, $cacheStock)['raison'] !== null);
            }
            $valorisation = $this->db->fetchAssociative(
                'SELECT COALESCE(SUM(s.solde * a.cout_moyen_pondere), 0) AS valeur,
                        COUNT(CASE WHEN s.solde <> 0 AND a.cout_moyen_pondere IS NULL THEN 1 END) AS inconnus
                 FROM article_stock a JOIN (
                     SELECT article_id, SUM(variation_quantite) AS solde FROM mouvement_stock GROUP BY article_id
                 ) s ON s.article_id = a.id',
            );

            return compact('suggestions', 'ruptures', 'sousSeuil', 'indisponibles', 'valorisation');
        });
    }

    private static function formaterQuantite(int $milliUnites): string
    {
        $quantite = abs($milliUnites);
        $decimal = sprintf('%d.%03d', intdiv($quantite, 1000), $quantite % 1000);

        return ($milliUnites < 0 ? '-' : '').rtrim(rtrim($decimal, '0'), '.');
    }
}
