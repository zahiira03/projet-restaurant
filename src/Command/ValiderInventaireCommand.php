<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ValidationInventaire;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:inventaire:valider', description: 'Applique les écarts de comptage d’un inventaire existant.')]
final class ValiderInventaireCommand
{
    public function __construct(private readonly ValidationInventaire $validation)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument(description: 'Identifiant de l’inventaire')] int $id): int
    {
        try {
            $valide = $this->validation->valider($id);
        } catch (\DomainException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success($valide ? 'Inventaire validé.' : 'Cet inventaire est déjà validé.');

        return Command::SUCCESS;
    }
}
