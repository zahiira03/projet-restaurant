<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Plat;
use Doctrine\DBAL\Connection;

final class RepartitionPrixFacture
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @param list<Plat> $portions
     *  @return list<string>
     */
    public function repartir(string $prixFacture, array $portions): array
    {
        $total = self::enCentimes($prixFacture);
        if (count($portions) === 1) {
            return [$prixFacture];
        }

        $poids = array_map(static fn (Plat $plat): int => self::enCentimes($plat->getPrixCarte()), $portions);
        $somme = array_sum($poids);
        if ($somme === 0) {
            $poids = array_fill(0, count($portions), 1);
            $somme = count($portions);
        }

        $quotients = $parts = $restes = [];
        foreach ($poids as $index => $p) {
            // Le produit de deux montants DECIMAL(10,2) en centimes peut dépasser PHP_INT_MAX.
            $quotients[$p] ??= $this->db->fetchAssociative(
                'SELECT produit DIV ? AS part, MOD(produit, ?) AS reste
                 FROM (SELECT CAST(? AS DECIMAL(30,0)) * CAST(? AS DECIMAL(30,0)) AS produit) AS calcul',
                [$somme, $somme, $total, $p],
            );
            $parts[$index] = (int) $quotients[$p]['part'];
            $restes[$index] = (int) $quotients[$p]['reste'];
        }

        $ordre = array_keys($parts);
        usort($ordre, static fn (int $a, int $b): int => ($restes[$b] <=> $restes[$a]) ?: ($a <=> $b));
        $centimesNonDistribues = $total - array_sum($parts);
        foreach (array_slice($ordre, 0, $centimesNonDistribues) as $index) {
            ++$parts[$index];
        }

        return array_map(static fn (int $part): string => sprintf('%d.%02d', intdiv($part, 100), $part % 100), $parts);
    }

    private static function enCentimes(string $montant): int
    {
        [$dirhams, $centimes] = explode('.', $montant, 2) + ['', ''];

        return (int) ($dirhams.str_pad($centimes, 2, '0'));
    }
}
