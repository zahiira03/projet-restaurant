<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class UtilisateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Utilisateur::class);
    }

    public function rechercher(string $texte, ?RoleUtilisateur $role, ?bool $actif, int $page): array
    {
        $taille = 12;
        $requete = $this->createQueryBuilder('u');
        if ($texte !== '') {
            $motif = strtr($texte, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $requete->andWhere("u.nom LIKE :texte ESCAPE '!' OR u.email LIKE :texte ESCAPE '!'")
                ->setParameter('texte', '%'.$motif.'%');
        }
        if ($role !== null) {
            $requete->andWhere('u.role = :role')->setParameter('role', $role->value);
        }
        if ($actif !== null) {
            $requete->andWhere('u.actif = :actif')->setParameter('actif', $actif);
        }

        $total = (int) (clone $requete)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / $taille));
        $page = min(max(1, $page), $pages);
        $debut = ($page - 1) * $taille;
        $comptes = $requete->orderBy('u.nom', 'ASC')->addOrderBy('u.id', 'ASC')
            ->setFirstResult($debut)->setMaxResults($taille)->getQuery()->getResult();

        return [
            'comptes' => $comptes, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'premier' => $total > 0 ? $debut + 1 : 0, 'dernier' => $debut + count($comptes),
        ];
    }
}
