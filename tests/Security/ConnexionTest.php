<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\DataFixtures\RestaurantFixtures;
use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

final class ConnexionTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $db;
    private string $motDePasse;

    protected function setUp(): void
    {
        $this->client = self::createClient([], ['REMOTE_ADDR' => '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $em->getConnection();
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('SELECT DATABASE()'));
        self::assertStringStartsWith('8.', (string) $this->db->fetchOne('SELECT VERSION()'));
        $this->db->beginTransaction();
        $this->motDePasse = bin2hex(random_bytes(16));
        // La base de test peut déjà contenir les comptes de démo. Isoler leurs identifiants dans la transaction.
        $this->db->executeStatement(
            "UPDATE utilisateur SET email = NULL WHERE email IN ('serveur@restaurant.example', 'cuisine@restaurant.example', 'gerant@restaurant.example')",
        );
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        (new RestaurantFixtures($hasher, 'test', $this->motDePasse))->load($em);

        $compte = new Utilisateur('Compte inactif', RoleUtilisateur::SERVEUR);
        $compte->activerConnexion('inactif-test-'.bin2hex(random_bytes(5)).'@restaurant.example', $hasher->hashPassword($compte, $this->motDePasse));
        $em->persist($compte);
        $em->flush();
        $this->emailInactif = $compte->getUserIdentifier();
        $this->db->update('utilisateur', ['actif' => 0], ['id' => $compte->getId()]);
        $em->clear();
    }

    private string $emailInactif;

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        parent::tearDown();
    }

    public static function espaces(): iterable
    {
        yield 'serveur' => ['serveur', '/salle'];
        yield 'cuisine' => ['cuisine', '/cuisine'];
        yield 'gérant' => ['gerant', '/admin/ingredients'];
    }

    #[DataProvider('espaces')]
    public function testChaqueRoleArriveDansSonEspace(string $identifiant, string $espace): void
    {
        $this->client->request('GET', '/login');
        $cookieAvant = $this->client->getCookieJar()->get('MOCKSESSID')->getValue();
        $this->soumettre($identifiant.'@restaurant.example', $this->motDePasse);
        self::assertResponseRedirects('/');
        self::assertNotSame($cookieAvant, $this->client->getCookieJar()->get('MOCKSESSID')->getValue());
        $this->client->followRedirect();
        self::assertResponseRedirects($espace);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        if ($identifiant !== 'gerant') {
            $this->client->request('GET', '/admin/ingredients');
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testVisiteurRedirigeVersLogin(): void
    {
        $this->client->request('GET', '/admin/ingredients');
        self::assertResponseRedirects('/login');
    }

    public function testCompteInactifRefuseAvecMessageGenerique(): void
    {
        $this->soumettre($this->emailInactif, $this->motDePasse);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        $message = $this->client->getCrawler()->filter('[role="alert"]')->text();
        $this->soumettre('absent@restaurant.example', $this->motDePasse);
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role="alert"]', $message);
        $this->soumettre('gerant@restaurant.example', 'MotDePasseIncorrect');
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role="alert"]', $message);
    }

    public function testConnexionRefuseUnJetonInvalide(): void
    {
        $this->soumettre('serveur@restaurant.example', $this->motDePasse, 'invalide');
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/salle');
        self::assertResponseRedirects('/login');
    }

    public function testApresCinqEchecsLaTentativeSuivanteEstLimitee(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->soumettre('serveur@restaurant.example', 'MotDePasseIncorrect');
            self::assertResponseRedirects('/login');
            self::assertNotInstanceOf(TooManyLoginAttemptsAuthenticationException::class, $this->client->getSession()->get(SecurityRequestAttributes::AUTHENTICATION_ERROR));
        }
        $this->soumettre('serveur@restaurant.example', $this->motDePasse);
        self::assertResponseRedirects('/login');
        self::assertInstanceOf(TooManyLoginAttemptsAuthenticationException::class, $this->client->getSession()->get(SecurityRequestAttributes::AUTHENTICATION_ERROR));
    }

    public function testDeconnexionExigePostEtCsrfPuisInvalideLaSession(): void
    {
        $this->soumettre('serveur@restaurant.example', $this->motDePasse);
        $this->client->followRedirect();
        $this->client->followRedirect();
        $jeton = $this->client->getCrawler()->filter('form[action="/logout"] input[name="_csrf_token"]')->attr('value');
        $this->client->request('GET', '/logout');
        self::assertResponseStatusCodeSame(405);
        $this->client->request('POST', '/logout', ['_csrf_token' => 'invalide']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/salle');
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/logout', ['_csrf_token' => $jeton]);
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/salle');
        self::assertResponseRedirects('/login');
    }

    public function testCommandeCreeSeulementLePremierGerant(): void
    {
        $this->db->executeStatement('UPDATE utilisateur SET actif = 0 WHERE role = ?', [RoleUtilisateur::GERANT->value]);
        $application = new Application(self::$kernel);
        $commande = new CommandTester($application->find('app:utilisateur:creer-gerant'));
        $email = 'premier-gerant-'.bin2hex(random_bytes(5)).'@restaurant.example';
        $commande->setInputs([$this->motDePasse]);
        self::assertSame(0, $commande->execute(['email' => strtoupper($email), 'nom' => 'Premier gérant']));
        self::assertStringNotContainsString($this->motDePasse, $commande->getDisplay());

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $compte = $em->getRepository(Utilisateur::class)->findOneBy(['email' => $email]);
        self::assertSame(RoleUtilisateur::GERANT, $compte->getRole());
        self::assertTrue($compte->estActif());
        self::assertNotSame($this->motDePasse, $compte->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($compte, $this->motDePasse));

        $commande->setInputs([$this->motDePasse]);
        self::assertSame(1, $commande->execute(['email' => 'autre-gerant@restaurant.example', 'nom' => 'Autre gérant']));
    }

    public function testGerantCreeEmployeEtPremiereConnexionImposeUnNouveauMotDePasse(): void
    {
        $this->ouvrirEspace('gerant');
        $email = 'nouveau@restaurant.example';
        $this->envoyerCreation(['form[nom]' => 'Nouvel employé', 'form[email]' => 'NOUVEAU@restaurant.example', 'form[role]' => 'SERVEUR']);
        self::assertResponseStatusCodeSame(201);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $temporaire = $this->client->getCrawler()->filter('#mot-de-passe-temporaire')->text();
        $compte = $this->compte($email);
        self::assertSame('SERVEUR', $compte['role']);
        self::assertSame(1, (int) $compte['changement_mot_de_passe_requis']);
        self::assertNotSame($temporaire, $compte['mot_de_passe_hache']);
        self::assertTrue(password_verify($temporaire, $compte['mot_de_passe_hache']));
        $this->client->request('GET', '/admin/utilisateurs');
        self::assertSelectorNotExists('#mot-de-passe-temporaire');
        $this->envoyerCreation(['form[nom]' => 'Nouvel employé', 'form[email]' => $email, 'form[role]' => 'SERVEUR']);
        self::assertSelectorNotExists('#mot-de-passe-temporaire');
        $this->client->submitForm('Se déconnecter');

        $this->soumettre($email, $temporaire);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseRedirects('/changer-mot-de-passe', 303);
        $this->client->request('GET', '/salle');
        self::assertResponseRedirects('/changer-mot-de-passe', 303);
        $this->client->request('POST', '/admin/utilisateurs');
        self::assertResponseRedirects('/changer-mot-de-passe', 303);
        $this->client->request('GET', '/changer-mot-de-passe');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/salle"]');

        $nouveau = bin2hex(random_bytes(16));
        $this->envoyerChangement($nouveau, 'invalide');
        self::assertSame(1, (int) $this->compte($email)['changement_mot_de_passe_requis']);
        $this->envoyerChangement($temporaire);
        self::assertSelectorTextContains('main', 'différent du mot de passe temporaire');
        self::assertSame(1, (int) $this->compte($email)['changement_mot_de_passe_requis']);

        $this->envoyerChangement($nouveau);
        self::assertResponseRedirects('/login', 303);
        $compte = $this->compte($email);
        self::assertSame(0, (int) $compte['changement_mot_de_passe_requis']);
        self::assertTrue(password_verify($nouveau, $compte['mot_de_passe_hache']));
        $this->client->request('GET', '/salle');
        self::assertResponseRedirects('/login');
        $this->soumettre($email, $temporaire);
        self::assertResponseRedirects('/login');
        $this->soumettre($email, $nouveau);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseRedirects('/salle');
    }

    public static function rolesSansCreation(): iterable
    {
        yield 'serveur' => ['serveur'];
        yield 'cuisine' => ['cuisine'];
    }

    #[DataProvider('rolesSansCreation')]
    public function testLesAutresRolesNePeuventPasCreerDeCompte(string $role): void
    {
        $this->ouvrirEspace($role);
        $this->client->request('GET', '/admin/utilisateurs');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/utilisateurs', ['form' => [
            'nom' => 'Interdit', 'email' => 'interdit@restaurant.example', 'role' => 'CUISINE',
        ]]);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->compte('interdit@restaurant.example'));
    }

    public function testCreationVerifieChampsRoleEmailUniqueEtCsrf(): void
    {
        $this->ouvrirEspace('gerant');
        $donnees = ['nom' => 'Employé test', 'email' => 'controle@restaurant.example', 'role' => 'CUISINE'];
        foreach ([
            [['email' => 'GERANT@restaurant.example'], 'déjà utilisée'],
            [['role' => 'GERANT'], 'valid'],
            [['nom' => '', 'email' => 'email-invalide'], 'valid'],
            [['_token' => 'invalide'], 'CSRF'],
        ] as [$variantes, $erreur]) {
            $page = $this->client->request('GET', '/admin/utilisateurs');
            $jeton = $page->filter('input[name="form[_token]"]')->attr('value');
            $this->client->request('POST', '/admin/utilisateurs', ['form' => $variantes + $donnees + ['_token' => $jeton]]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('main', $erreur);
            self::assertSelectorNotExists('#mot-de-passe-temporaire');
            self::assertFalse($this->compte('controle@restaurant.example'));
        }

        $this->envoyerCreation(['form[nom]' => $donnees['nom'], 'form[email]' => $donnees['email'], 'form[role]' => 'CUISINE']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('CUISINE', $this->compte($donnees['email'])['role']);
    }

    private function compte(string $email): array|false
    {
        return $this->db->fetchAssociative(
            'SELECT role, mot_de_passe_hache, changement_mot_de_passe_requis FROM utilisateur WHERE email = ?', [$email],
        );
    }

    private function ouvrirEspace(string $role): void
    {
        $this->soumettre($role.'@restaurant.example', $this->motDePasse);
        $this->client->followRedirect();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    private function envoyerCreation(array $champs): void
    {
        $this->client->request('GET', '/admin/utilisateurs');
        $this->client->submitForm('Créer le compte', $champs);
    }

    private function envoyerChangement(string $motDePasse, ?string $jeton = null): void
    {
        $page = $this->client->request('GET', '/changer-mot-de-passe');
        $jeton ??= $page->filter('input[name="form[_token]"]')->attr('value');
        $this->client->request('POST', '/changer-mot-de-passe', ['form' => [
            'motDePasse' => ['first' => $motDePasse, 'second' => $motDePasse], '_token' => $jeton,
        ]]);
    }

    private function soumettre(string $email, string $motDePasse, ?string $jeton = null): void
    {
        $page = $this->client->request('GET', '/login');
        $jeton ??= $page->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/login', ['_username' => $email, '_password' => $motDePasse, '_csrf_token' => $jeton]);
    }
}
