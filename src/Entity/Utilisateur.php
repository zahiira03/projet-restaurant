<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RoleUtilisateur;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 254, unique: true, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $motDePasseHache = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $actif = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $changementMotDePasseRequis = false;

    public function __construct(
        #[ORM\Column(length: 150)]
        private string $nom,
        #[ORM\Column(length: 10, enumType: RoleUtilisateur::class)]
        private RoleUtilisateur $role,
    ) {
        if (trim($nom) === '' || mb_strlen($nom) > 150) {
            throw new \InvalidArgumentException('Le nom doit contenir entre 1 et 150 caractères.');
        }
    }

    public static function normaliserEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public function activerConnexion(string $email, string $motDePasseHache, bool $temporaire = false): void
    {
        $email = self::normaliserEmail($email);
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $motDePasseHache === '') {
            throw new \InvalidArgumentException('Identifiants de connexion invalides.');
        }

        $this->email = $email;
        $this->motDePasseHache = $motDePasseHache;
        $this->actif = true;
        $this->changementMotDePasseRequis = $temporaire;
    }

    public function doitChangerMotDePasse(): bool
    {
        return $this->changementMotDePasseRequis;
    }

    public function remplacerMotDePasseTemporaire(string $hachage): void
    {
        if (!$this->actif || !$this->changementMotDePasseRequis || $hachage === '') {
            throw new \DomainException('Le compte ne requiert plus de changement de mot de passe.');
        }

        $this->motDePasseHache = $hachage;
        $this->changementMotDePasseRequis = false;
    }

    public function desactiver(): void
    {
        $this->actif = false;
    }

    public function reinitialiserMotDePasse(string $hachage, bool $temporaire): void
    {
        if (!$this->actif || $hachage === '') {
            throw new \DomainException('Le compte doit être actif et le hachage doit être renseigné.');
        }

        $this->motDePasseHache = $hachage;
        $this->changementMotDePasseRequis = $temporaire;
    }

    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self || !$user->actif || $this->id !== $user->id
            || $this->email !== $user->email || $this->role !== $user->role
            || $this->motDePasseHache === null || $user->motDePasseHache === null) {
            return false;
        }

        return hash_equals($this->motDePasseHache, $user->motDePasseHache)
            || hash_equals($this->motDePasseHache, hash('sha256', $user->motDePasseHache))
            || hash_equals($this->motDePasseHache, hash('crc32c', $user->motDePasseHache));
    }

    public function getUserIdentifier(): string
    {
        return $this->email ?? '';
    }

    public function getRoles(): array
    {
        return ['ROLE_'.$this->role->value];
    }

    public function getPassword(): ?string
    {
        return $this->motDePasseHache;
    }

    public function estActif(): bool
    {
        return $this->actif;
    }

    public function __serialize(): array
    {
        $donnees = get_mangled_object_vars($this);
        $donnees["\0".self::class."\0motDePasseHache"] = $this->motDePasseHache === null
            ? null : hash('sha256', $this->motDePasseHache);

        return $donnees;
    }

    public function eraseCredentials(): void
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getRole(): RoleUtilisateur
    {
        return $this->role;
    }
}
