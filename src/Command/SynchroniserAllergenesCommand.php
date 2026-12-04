<?php

declare(strict_types=1);

namespace App\Command;

use App\OpenFoodFacts\OpenFoodFactsIndisponible;
use App\Service\SynchronisationAllergenes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:allergenes:synchroniser', description: 'Interroge Open Food Facts pour les ingrédients rattachés à un code-barres.')]
final class SynchroniserAllergenesCommand
{
    public function __construct(private readonly SynchronisationAllergenes $synchronisation)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Réinterroger aussi les fiches déjà lues (les validations du gérant restent intactes)')] bool $tous = false,
    ): int {
        $ids = $this->synchronisation->ingredientsASynchroniser($tous);
        if ($ids === []) {
            $io->success('Aucun ingrédient à synchroniser.');

            return Command::SUCCESS;
        }

        $echecs = 0;
        foreach ($ids as $id) {
            try {
                $statut = $this->synchronisation->synchroniser($id);
                $io->writeln(sprintf('Ingrédient %d : %s', $id, $statut->libelle()));
            } catch (OpenFoodFactsIndisponible $exception) {
                ++$echecs;
                $io->warning(sprintf('Ingrédient %d inchangé : %s', $id, $exception->getMessage()));
            }
        }

        if ($echecs > 0) {
            $io->warning(sprintf('%d ingrédient(s) non synchronisé(s). Relancez la commande plus tard.', $echecs));

            return Command::FAILURE;
        }

        $io->success(sprintf('%d ingrédient(s) synchronisé(s).', count($ids)));

        return Command::SUCCESS;
    }
}
