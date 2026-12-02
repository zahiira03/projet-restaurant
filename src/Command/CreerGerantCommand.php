<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Security\PolitiqueMotDePasse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:utilisateur:creer-gerant', description: 'Crée le premier compte gérant du restaurant.')]
final class CreerGerantCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly PolitiqueMotDePasse $politique,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument] string $email, #[Argument] string $nom): int
    {
        $question = new Question('Mot de passe (12 à 72 octets)');
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        $motDePasse = $io->askQuestion($question);
        $erreur = $this->politique->erreur($motDePasse);
        if ($erreur !== null) {
            $io->error($erreur);

            return Command::FAILURE;
        }

        try {
            $compte = new Utilisateur($nom, RoleUtilisateur::GERANT);
            $email = Utilisateur::normaliserEmail($email);
            $compte->activerConnexion($email, $this->hasher->hashPassword($compte, $motDePasse));
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $db = $this->em->getConnection();
        if ((int) $db->fetchOne("SELECT GET_LOCK(CONCAT(DATABASE(), ':premier-gerant'), 5)") !== 1) {
            $io->error('Impossible de réserver la création du premier gérant.');

            return Command::FAILURE;
        }

        try {
            $utilisateurs = $this->em->getRepository(Utilisateur::class);
            if ($utilisateurs->count(['role' => RoleUtilisateur::GERANT, 'actif' => true]) > 0 || $utilisateurs->count(['email' => $email]) > 0) {
                $io->error('Un gérant actif existe déjà ou cette adresse e-mail est utilisée.');

                return Command::FAILURE;
            }
            $this->em->persist($compte);
            $this->em->flush();
        } finally {
            $db->executeQuery("SELECT RELEASE_LOCK(CONCAT(DATABASE(), ':premier-gerant'))");
        }

        $io->success('Compte gérant créé.');

        return Command::SUCCESS;
    }
}
