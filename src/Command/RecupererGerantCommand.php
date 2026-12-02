<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Security\PolitiqueMotDePasse;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:utilisateur:recuperer-gerant', description: 'Remplace le mot de passe d’un gérant actif et révoque ses anciennes sessions.')]
final class RecupererGerantCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly PolitiqueMotDePasse $politique,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument] string $email): int
    {
        $compte = $this->em->getRepository(Utilisateur::class)->findOneBy([
            'email' => Utilisateur::normaliserEmail($email),
            'role' => RoleUtilisateur::GERANT,
            'actif' => true,
        ]);
        if ($compte === null) {
            $io->error('Aucun gérant actif ne correspond à cette adresse.');

            return Command::FAILURE;
        }

        $question = new Question('Nouveau mot de passe (12 à 72 octets)');
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        $nouveau = $io->askQuestion($question);
        $erreur = $this->politique->erreur($nouveau);
        if ($erreur !== null) {
            $io->error($erreur);

            return Command::FAILURE;
        }

        $modifie = $this->em->wrapInTransaction(function () use ($compte, $nouveau): bool {
            $courant = $this->em->find(Utilisateur::class, $compte->getId(), LockMode::PESSIMISTIC_WRITE);
            if ($courant?->getRole() !== RoleUtilisateur::GERANT || !$courant->estActif() || $this->hasher->isPasswordValid($courant, $nouveau)) {
                return false;
            }
            $courant->reinitialiserMotDePasse($this->hasher->hashPassword($courant, $nouveau), temporaire: false);

            return true;
        });
        if (!$modifie) {
            $io->error('Le compte doit être actif et le nouveau mot de passe différent de l’ancien.');

            return Command::FAILURE;
        }

        $io->success('Mot de passe remplacé. Les anciennes sessions seront refusées à leur prochaine requête protégée.');

        return Command::SUCCESS;
    }
}
