<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ConfirmationFabrication;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:fabrication:confirmer', description: 'Confirme un lot existant et réévalue les lignes en attente.')]
final class ConfirmerFabricationCommand
{
    public function __construct(private readonly ConfirmationFabrication $fabrication)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument] int $id): int
    {
        try {
            $confirmee = $this->fabrication->confirmer($id);
        } catch (\DomainException|\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success($confirmee ? 'Fabrication confirmée.' : 'Fabrication déjà confirmée.');

        return Command::SUCCESS;
    }
}
