<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Fabrication;
use App\Entity\Recette;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:fabrication:saisir', description: 'Enregistre le rendement réel d’un lot avant sa confirmation.')]
final class SaisirFabricationCommand
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument] int $recetteId, #[Argument] string $rendementReel): int
    {
        $recette = $this->em->find(Recette::class, $recetteId);
        if ($recette === null) {
            $io->error('Recette introuvable.');

            return Command::FAILURE;
        }

        try {
            $fabrication = new Fabrication($recette, new \DateTimeImmutable(), $rendementReel);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->em->persist($fabrication);
        $this->em->flush();
        $io->success('Lot enregistré. Identifiant à confirmer : '.$fabrication->getId());

        return Command::SUCCESS;
    }
}
