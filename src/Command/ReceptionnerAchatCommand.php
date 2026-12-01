<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ReceptionAchat;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:achat:receptionner', description: 'Réceptionne un achat et enregistre les entrées de stock.')]
final class ReceptionnerAchatCommand
{
    public function __construct(private readonly ReceptionAchat $reception)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument(description: 'Identifiant de l’achat')] int $id): int
    {
        try {
            $receptionne = $this->reception->receptionner($id);
        } catch (\DomainException|\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success($receptionne ? 'Achat réceptionné.' : 'Cet achat a déjà été réceptionné.');

        return Command::SUCCESS;
    }
}
