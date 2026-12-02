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

    private function soumettre(string $email, string $motDePasse, ?string $jeton = null): void
    {
        $page = $this->client->request('GET', '/login');
        $jeton ??= $page->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/login', ['_username' => $email, '_password' => $motDePasse, '_csrf_token' => $jeton]);
    }
}
