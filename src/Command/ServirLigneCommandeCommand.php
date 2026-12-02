<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ServiceLigneCommande;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:commande:service', description: 'Marque les portions prêtes, confirme la cuisine ou sert une ligne de commande.')]
final class ServirLigneCommandeCommand
{
    public function __construct(private readonly ServiceLigneCommande $service)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'portion-prete, confirmer-cuisine ou servir')] string $action,
        #[Argument(description: 'Identifiant de la ligne de commande')] int $ligneId,
        #[Argument(description: 'Identifiant de la portion pour portion-prete')] ?int $portionId = null,
    ): int {
        try {
            if (($action === 'portion-prete') !== ($portionId !== null)) {
                throw new \DomainException('Un identifiant de portion est requis uniquement pour portion-prete.');
            }

            switch ($action) {
                case 'portion-prete':
                    $this->service->marquerPortionPrete($ligneId, $portionId);
                    $io->success('Portion prête.');
                    break;
                case 'confirmer-cuisine':
                    $this->service->confirmerCuisine($ligneId);
                    $io->success('Ligne confirmée en cuisine.');
                    break;
                case 'servir':
                    $io->success($this->service->servir($ligneId) ? 'Ligne servie.' : 'Cette ligne est déjà servie.');
                    break;
                default:
                    throw new \DomainException('Action inconnue. Utilisez portion-prete, confirmer-cuisine ou servir.');
            }
        } catch (\DomainException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
