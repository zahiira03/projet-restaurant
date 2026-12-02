<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\LigneCommande;
use App\Enum\StatutLigneCommande;
use App\Service\ValidationLigneCommande;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:commande:valider-ligne', description: 'Valide une ligne de commande et réserve ses composants.')]
final class ValiderLigneCommandeCommand
{
    public function __construct(
        private readonly ValidationLigneCommande $validation,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument(description: 'Identifiant de la ligne de commande')] int $id): int
    {
        try {
            $validee = $this->validation->valider($id);
        } catch (\DomainException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if ($this->em->find(LigneCommande::class, $id)->getStatut() === StatutLigneCommande::EN_ATTENTE_FABRICATION) {
            $io->note('Disponible après fabrication');

            return Command::SUCCESS;
        }

        $io->success($validee ? 'Ligne validée, stock réservé.' : 'Cette ligne est déjà validée.');

        return Command::SUCCESS;
    }
}
