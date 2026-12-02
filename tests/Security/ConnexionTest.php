<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\DataFixtures\RestaurantFixtures;
use App\Entity\CategorieIngredient;
use App\Entity\Commande;
use App\Entity\Inventaire;
use App\Entity\MouvementStock;
use App\Entity\ReservationStock;
use App\Enum\StatutInventaire;
use App\Enum\StatutReservationStock;
use App\Enum\TypeMouvementStock;
use App\Entity\Recette;
use App\Entity\Plat;
use App\Entity\ArticleStock;
use App\Entity\Menu;
use App\Entity\Utilisateur;
use App\Enum\UniteReference;
use App\Enum\TypeArticleStock;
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
        $hachageExistant = $this->compte('gerant@restaurant.example')['mot_de_passe_hache'];
        $nombreComptes = $this->db->fetchOne('SELECT COUNT(*) FROM utilisateur');
        foreach (self::motsDePasseRefuses() as $refuse => $message) {
            $commande->setInputs([$refuse]);
            self::assertSame(1, $commande->execute(['email' => $email, 'nom' => 'Premier gérant']));
            self::assertStringContainsString($message, $commande->getDisplay());
            self::assertFalse($this->compte($email));
            self::assertSame($nombreComptes, $this->db->fetchOne('SELECT COUNT(*) FROM utilisateur'));
            self::assertSame($hachageExistant, $this->compte('gerant@restaurant.example')['mot_de_passe_hache']);
        }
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

    public function testCategoriesGestionEtCatalogue(): void
    {
        $this->ouvrirEspace('gerant');
        foreach (['plats', 'ingredients'] as $type) {
            $url = '/admin/categories/'.$type;
            $table = $type === 'plats' ? 'categorie_plat' : 'categorie_ingredient';
            $this->client->request('GET', $url.'/nouvelle');
            $this->client->submitForm('Enregistrer', ['form[nom]' => 'Catégorie test']);
            self::assertResponseRedirects($url, 303);
            $categorie = $this->db->fetchOne("SELECT id FROM $table WHERE nom = ?", ['Catégorie test']);
            self::assertNotFalse($categorie);
            $this->client->request('GET', $url.'/'.$categorie.'/modifier');
            $this->client->submitForm('Enregistrer', ['form[nom]' => 'Catégorie renommée']);
            self::assertResponseRedirects($url, 303);
            self::assertSame('Catégorie renommée', $this->db->fetchOne("SELECT nom FROM $table WHERE id = ?", [$categorie]));
        }

        $f = $this->db->fetchAssociative("SELECT id, categorie_id FROM article_stock WHERE nom = 'Farine'");
        $url = '/admin/ingredients/'.$f['id'].'/modifier';
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Enregistrer', ['ingredient[categorie]' => '']);
        self::assertResponseRedirects('/admin/ingredients', 303);
        self::assertNull($this->db->fetchOne('SELECT categorie_id FROM article_stock WHERE id = ?', [$f['id']]));
        $this->client->request('GET', $url);
        $this->client->submitForm('Enregistrer', ['ingredient[categorie]' => (string) $f['categorie_id']]);
        self::assertResponseRedirects('/admin/ingredients', 303);

        $plat = $this->db->fetchAssociative("SELECT id, categorie_id FROM plat WHERE nom = 'Bolognaise'");
        $this->client->request('GET', '/admin/plats/'.$plat['id'].'/modifier');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[data-composant] option[data-categorie="preparations"]');
        $this->client->submitForm('Enregistrer', ['plat[categorie]' => '']);
        self::assertResponseRedirects('/admin/plats', 303);
        self::assertNull($this->db->fetchOne('SELECT categorie_id FROM plat WHERE id = ?', [$plat['id']]));
        $this->client->request('GET', '/admin/plats/'.$plat['id'].'/modifier');
        $this->client->submitForm('Enregistrer', ['plat[categorie]' => (string) $plat['categorie_id']]);
        self::assertResponseRedirects('/admin/plats', 303);
        $this->client->followRedirect();

        $this->client->submitForm('Se déconnecter');
        $this->ouvrirEspace('serveur');
        $this->client->submitForm('Créer le brouillon', ['form[table]' => '105']);
        $this->client->followRedirect();
        self::assertSelectorExists('input[type="radio"][value="plat-'.$plat['id'].'"][data-categorie="'.$plat['categorie_id'].'"]');
        self::assertSelectorExists('input[type="radio"][data-categorie="menus"]');
        $this->client->request('GET', '/admin/categories/plats');
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnePreparationNePeutPasRecevoirDeCategorieIngredient(): void
    {
        $preparation = new ArticleStock('Préparation test', TypeArticleStock::PREPARATION, UniteReference::G);

        $this->expectException(\DomainException::class);
        $preparation->definirCategorie(new CategorieIngredient('Épicerie'));
    }

    public function testRechercheFiltresEtPaginationDesUtilisateurs(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        for ($numero = 1; $numero <= 13; ++$numero) {
            $em->persist(new Utilisateur(sprintf('Pagination test %02d', $numero), RoleUtilisateur::SERVEUR));
        }
        $em->persist(new Utilisateur('Pagination test Cuisine', RoleUtilisateur::CUISINE));
        $em->flush();

        $this->ouvrirEspace('gerant');
        $url = '/admin/utilisateurs?q=Pagination+test&role=SERVEUR&statut=inactif';
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.utilisateurs-pagination', 'Affichage de 1 à 12 sur 13 utilisateurs');
        self::assertSelectorNotExists('[data-actions]');
        $this->client->clickLink('2');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.utilisateurs-pagination', 'Affichage de 13 à 13 sur 13 utilisateurs');
        self::assertSelectorTextContains('tbody', 'Pagination test 13');

        $this->client->request('GET', '/admin/utilisateurs?q='.urlencode($this->emailInactif));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.utilisateurs-pagination', 'Affichage de 1 à 1 sur 1 utilisateurs');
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

        $hachageTemporaire = $compte['mot_de_passe_hache'];
        foreach (self::motsDePasseRefuses() as $refuse => $message) {
            $this->envoyerChangement($refuse);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('main', $message);
            self::assertSame($hachageTemporaire, $this->compte($email)['mot_de_passe_hache']);
            self::assertSame(1, (int) $this->compte($email)['changement_mot_de_passe_requis']);
        }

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

    public function testDesactivationRevoqueUneSessionEtConserveLesCommandes(): void
    {
        $email = 'serveur@restaurant.example';
        $id = $this->idCompte($email);
        $commandes = $this->db->fetchFirstColumn('SELECT id FROM commande WHERE saisie_par_id = ? ORDER BY id', [$id]);
        self::assertNotEmpty($commandes);
        $employe = $this->sessionIndependante($email, $this->motDePasse, '/salle');

        $this->ouvrirEspace('gerant');
        $this->actionEmploye($id, 'desactiver');
        self::assertResponseRedirects('/admin/utilisateurs', 303);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT actif FROM utilisateur WHERE id = ?', [$id]));
        self::assertSame($commandes, $this->db->fetchFirstColumn('SELECT id FROM commande WHERE saisie_par_id = ? ORDER BY id', [$id]));

        $employe->request('GET', '/salle');
        self::assertSame('/login', parse_url((string) $employe->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $this->soumettreDans($employe, $email, $this->motDePasse);
        self::assertSame('/login', parse_url((string) $employe->getResponse()->headers->get('Location'), PHP_URL_PATH));
    }

    public function testReinitialisationRevoqueUneSessionEtImposeLeChangement(): void
    {
        $email = 'cuisine@restaurant.example';
        $id = $this->idCompte($email);
        $employe = $this->sessionIndependante($email, $this->motDePasse, '/cuisine');

        $this->ouvrirEspace('gerant');
        $this->actionEmploye($id, 'reinitialiser');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $temporaire = $this->client->getCrawler()->filter('#mot-de-passe-temporaire')->text();
        $compte = $this->compte($email);
        self::assertSame(1, (int) $compte['changement_mot_de_passe_requis']);
        self::assertTrue(password_verify($temporaire, $compte['mot_de_passe_hache']));
        $this->client->request('GET', '/admin/utilisateurs');
        self::assertSelectorNotExists('#mot-de-passe-temporaire');

        $employe->request('GET', '/cuisine');
        self::assertSame('/login', parse_url((string) $employe->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $this->soumettreDans($employe, $email, $this->motDePasse);
        self::assertSame('/login', parse_url((string) $employe->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $this->soumettreDans($employe, $email, $temporaire);
        self::assertSame('/', parse_url((string) $employe->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $employe->request('GET', '/cuisine');
        self::assertSame('/changer-mot-de-passe', parse_url((string) $employe->getResponse()->headers->get('Location'), PHP_URL_PATH));
    }

    public function testActionsEmployeExigentPostRoleEtJetonSpecifique(): void
    {
        $email = 'cuisine@restaurant.example';
        $id = $this->idCompte($email);
        $avant = $this->compte($email);
        $serveur = $this->sessionIndependante('serveur@restaurant.example', $this->motDePasse, '/salle');
        $this->ouvrirEspace('gerant');
        $page = $this->client->request('GET', '/admin/utilisateurs');

        foreach (['desactiver' => 'reinitialiser', 'reinitialiser' => 'desactiver'] as $action => $autreAction) {
            $url = '/admin/utilisateurs/'.$id.'/'.$action;
            $jeton = $page->filter('form[action="/admin/utilisateurs/'.$id.'/'.$autreAction.'"] input[name="_token"]')->attr('value');
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(405);
            $this->client->request('POST', $url, ['_token' => $jeton]);
            self::assertResponseStatusCodeSame(403);
            $serveur->request('POST', $url, ['_token' => $jeton]);
            self::assertSame(403, $serveur->getResponse()->getStatusCode());
        }
        self::assertSame($avant, $this->compte($email));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT actif FROM utilisateur WHERE id = ?', [$id]));
    }

    public function testRecuperationGerantRevoqueSesAnciennesSessions(): void
    {
        $email = 'gerant@restaurant.example';
        $id = $this->idCompte($email);
        $gerant = $this->sessionIndependante($email, $this->motDePasse, '/admin/ingredients');
        $application = new Application(self::$kernel);
        $commande = new CommandTester($application->find('app:utilisateur:recuperer-gerant'));
        $avant = $this->compte($email);
        foreach (self::motsDePasseRefuses() as $refuse => $message) {
            $commande->setInputs([$refuse]);
            self::assertSame(1, $commande->execute(['email' => $email]));
            self::assertStringContainsString($message, $commande->getDisplay());
            self::assertSame($avant, $this->compte($email));
        }

        $nouveau = bin2hex(random_bytes(16));
        $commande->setInputs([$nouveau]);
        self::assertSame(0, $commande->execute(['email' => $email]));
        self::assertStringNotContainsString($nouveau, $commande->getDisplay());
        self::assertSame($id, $this->idCompte($email));

        $gerant->request('GET', '/admin/ingredients');
        self::assertSame('/login', parse_url((string) $gerant->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $this->soumettreDans($gerant, $email, $this->motDePasse);
        self::assertSame('/login', parse_url((string) $gerant->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $this->soumettreDans($gerant, $email, $nouveau);
        self::assertSame('/', parse_url((string) $gerant->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $gerant->request('GET', '/admin/ingredients');
        self::assertSame(200, $gerant->getResponse()->getStatusCode());
    }

    public function testSalleBrouillonPrivePuisCommandeValideePartagee(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $autre = new Utilisateur('Serveur B', RoleUtilisateur::SERVEUR);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $autre->activerConnexion('autre-serveur@restaurant.example', $hasher->hashPassword($autre, $this->motDePasse));
        $em->persist($autre);
        $bolognaise = $em->getRepository(Plat::class)->findOneBy(['nom' => 'Bolognaise']);
        $menu = new Menu('Formule disponible test', '95.00', $bolognaise);
        $em->persist($menu);
        $em->flush();
        $this->ouvrirEspace('serveur');
        $this->client->submitForm('Créer le brouillon', ['form[table]' => '92']);
        self::assertResponseStatusCodeSame(303);
        $url = parse_url((string) $this->client->getResponse()->headers->get('Location'), PHP_URL_PATH);
        $id = (int) basename($url);
        $this->client->followRedirect();

        $this->client->submitForm('Ajouter à la commande', ['form[article]' => 'menu-'.$menu->getId()]);
        self::assertResponseRedirects($url, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', '95.00 DH');
        $this->client->submitForm('Retirer');
        self::assertResponseRedirects($url, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Aucune ligne');

        $plat = $this->db->fetchOne("SELECT id FROM plat WHERE nom = 'Bolognaise'");
        $this->client->submitForm('Ajouter à la commande', ['form[article]' => 'plat-'.$plat]);
        $this->client->followRedirect();
        $page = $this->client->getCrawler();
        $jeton = $page->filter('form[action="'.$url.'/valider"] input[name="_token"]')->attr('value');
        $b = $this->sessionIndependante('autre-serveur@restaurant.example', $this->motDePasse, '/salle');
        $b->request('GET', $url);
        self::assertSame(403, $b->getResponse()->getStatusCode());
        $b->request('POST', $url, ['form' => ['article' => 'plat-'.$plat]]);
        self::assertSame(403, $b->getResponse()->getStatusCode());
        $sessionB = $b->getSession();
        $cleJeton = '_csrf/valider_commande_'.$id;
        $sessionB->set($cleJeton, $this->client->getSession()->get($cleJeton));
        $sessionB->save();
        $b->request('POST', $url.'/valider', ['_token' => $jeton]);
        self::assertSame(403, $b->getResponse()->getStatusCode());
        self::assertSame('BROUILLON', $this->db->fetchOne('SELECT statut FROM commande WHERE id = ?', [$id]));

        $this->client->request('POST', $url.'/valider', ['_token' => 'invalide']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', $url);
        $this->client->submitForm('Valider la commande');
        self::assertResponseRedirects($url, 303);
        self::assertSame('VALIDEE', $this->db->fetchOne('SELECT statut FROM commande WHERE id = ?', [$id]));
        $b->request('GET', $url);
        self::assertSame(200, $b->getResponse()->getStatusCode());
        self::assertSame(0, $b->getCrawler()->selectButton('Ajouter à la commande')->count());
    }

    public function testSalleRuptureAnnuleLaValidationPuisPreparationResteEnAttente(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $ingredient = $em->find(ArticleStock::class, $this->db->fetchOne("SELECT id FROM article_stock WHERE nom = 'Pâtes sèches'"));
        $preparation = new ArticleStock('Sauce de test', TypeArticleStock::PREPARATION, UniteReference::G);
        $fabrication = new Recette($preparation, '300');
        $fabrication->ajouterComposant($ingredient, '10');
        $recette = new Recette();
        $recette->ajouterComposant($preparation, '100');
        $platAttente = new Plat('Plat avec sauce de test', '20', $recette);
        foreach ([$preparation, $fabrication, $platAttente] as $objet) {
            $em->persist($objet);
        }
        $em->flush();
        $this->ouvrirEspace('serveur');
        $this->client->submitForm('Créer le brouillon', ['form[table]' => '93']);
        $url = parse_url((string) $this->client->getResponse()->headers->get('Location'), PHP_URL_PATH);
        $id = (int) basename($url);
        $disponible = $this->db->fetchOne("SELECT id FROM plat WHERE nom = 'Bolognaise'");
        $rupture = $this->db->fetchOne("SELECT id FROM plat WHERE nom = 'Verrine de tomates'");

        $this->client->request('GET', $url);
        self::assertSelectorExists('[data-salle-ajouter="plat-'.$disponible.'"]:not([disabled])');
        self::assertSelectorExists('[data-salle-ajouter="plat-'.$rupture.'"][disabled]');
        self::assertSelectorTextContains('[data-cle="plat-'.$platAttente->getId().'"]', 'Disponible après fabrication');

        $jeton = $this->client->getCrawler()->filter('#salle-ajouter input[name="form[_token]"]')->attr('value');
        $this->client->request('POST', $url, ['form' => ['article' => 'plat-'.$rupture, '_token' => $jeton]]);
        self::assertResponseRedirects($url, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Stock disponible insuffisant');
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM ligne_commande WHERE commande_id = ?', [$id]));

        $this->client->submitForm('Ajouter à la commande', ['form[article]' => 'plat-'.$disponible]);
        self::assertResponseRedirects($url, 303);

        // Une ligne déjà présente peut devenir indisponible avant la validation.
        $platDevenuIndisponible = $em->find(Plat::class, $rupture);
        $em->find(Commande::class, $id)->ajouterLigne($platDevenuIndisponible->getPrixCarte(), plat: $platDevenuIndisponible);
        $em->flush();
        $this->client->request('GET', $url);
        $this->client->submitForm('Valider la commande');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Stock disponible insuffisant');
        self::assertSame(['BROUILLON', 'BROUILLON'], $this->db->fetchFirstColumn('SELECT statut FROM ligne_commande WHERE commande_id = ? ORDER BY id', [$id]));
        self::assertSame(0, (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM reservation_stock r JOIN plat_commande p ON p.id = r.plat_commande_id
             JOIN ligne_commande l ON l.id = p.ligne_commande_id WHERE l.commande_id = ?', [$id],
        ));

        $this->client->submit($this->client->getCrawler()->filter('.salle-ligne')->reduce(
            static fn ($ligne): bool => str_contains($ligne->text(), 'Verrine de tomates'),
        )->selectButton('Retirer')->form());
        $this->client->followRedirect();
        $this->client->submitForm('Ajouter à la commande', ['form[article]' => 'plat-'.$platAttente->getId()]);
        $this->client->followRedirect();
        $this->client->submitForm('Valider la commande');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Disponible après fabrication');
        self::assertSame(['VALIDEE', 'EN_ATTENTE_FABRICATION'], $this->db->fetchFirstColumn('SELECT statut FROM ligne_commande WHERE commande_id = ? ORDER BY id', [$id]));
        self::assertSame('BROUILLON', $this->db->fetchOne('SELECT statut FROM commande WHERE id = ?', [$id]));
    }

    public function testCuisineEtServiceFormuleParDeuxServeurs(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $autre = new Utilisateur('Serveur B', RoleUtilisateur::SERVEUR);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $autre->activerConnexion('service-b@restaurant.example', $hasher->hashPassword($autre, $this->motDePasse));
        $em->persist($autre);
        $plat = $em->getRepository(Plat::class)->findOneBy(['nom' => 'Bolognaise']);
        $menu = new Menu('Formule double test', '100.00', $plat, 2);
        $em->persist($menu);
        $em->flush();

        $this->ouvrirEspace('serveur');
        $this->client->submitForm('Créer le brouillon', ['form[table]' => '94']);
        $url = parse_url((string) $this->client->getResponse()->headers->get('Location'), PHP_URL_PATH);
        $id = (int) basename($url);
        $this->client->followRedirect();
        $this->client->submitForm('Ajouter à la commande', ['form[article]' => 'menu-'.$menu->getId()]);
        $this->client->followRedirect();
        $this->client->submitForm('Valider la commande');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'confirmation cuisine requise');
        self::assertSame(0, $this->client->getCrawler()->selectButton('Servir')->count());

        $ligne = (int) $this->db->fetchOne('SELECT id FROM ligne_commande WHERE commande_id = ?', [$id]);
        $servir = $url.'/lignes/'.$ligne.'/servir';
        $b = $this->sessionIndependante('service-b@restaurant.example', $this->motDePasse, '/salle');
        $b->request('POST', $servir, ['_token' => 'invalide']);
        self::assertSame(403, $b->getResponse()->getStatusCode());
        $sessionB = $b->getSession();
        $jetonDirect = bin2hex(random_bytes(32));
        $sessionB->set('_csrf/servir_ligne_'.$id.'_'.$ligne, $jetonDirect);
        $sessionB->save();
        $b->request('POST', $servir, ['_token' => $jetonDirect]);
        $b->followRedirect();
        self::assertStringContainsString('la cuisine doit confirmer', $b->getCrawler()->filter('[role="alert"]')->text());
        $sorties = 'SELECT COUNT(*) FROM mouvement_stock m JOIN reservation_stock r ON r.id=m.reservation_stock_id
                    JOIN plat_commande p ON p.id=r.plat_commande_id WHERE p.ligne_commande_id=?';
        self::assertSame(0, (int) $this->db->fetchOne($sorties, [$ligne]));
        $cuisine = $this->sessionIndependante('cuisine@restaurant.example', $this->motDePasse, '/cuisine');
        self::assertStringContainsString('2 × Bolognaise', $cuisine->getCrawler()->filter('main')->text());
        $fiche = '/cuisine/commandes/'.$id;
        $page = $cuisine->request('GET', $fiche);
        $confirmer = $fiche.'/confirmer';
        $jeton = $page->filter('form[action="'.$confirmer.'"] input')->attr('value');
        self::assertTrue($page->selectButton('Commande prête')->getNode(0)->hasAttribute('disabled'));
        $b->request('POST', $confirmer, ['_token' => $jeton]);
        self::assertSame(403, $b->getResponse()->getStatusCode());
        $cuisine->request('POST', $confirmer, ['_token' => 'invalide']);
        self::assertSame(403, $cuisine->getResponse()->getStatusCode());
        $cuisine->request('POST', $confirmer, ['_token' => $jeton]);
        $cuisine->followRedirect();
        self::assertStringContainsString('Toutes les portions', $cuisine->getCrawler()->filter('[role="alert"]')->text());
        self::assertNull($this->db->fetchOne('SELECT date_confirmation_cuisine FROM ligne_commande WHERE id = ?', [$ligne]));

        $cuisine->submitForm('Lancer la préparation');
        $cuisine->followRedirect();
        self::assertSame('EN_PREPARATION', $this->db->fetchOne('SELECT statut_cuisine FROM ligne_commande WHERE id = ?', [$ligne]));
        for ($reste = 2; $reste > 0; --$reste) {
            $cuisine->submit($cuisine->getCrawler()->selectButton('Marquer prête')->first()->form());
            $cuisine->followRedirect();
        }
        self::assertFalse($cuisine->getCrawler()->selectButton('Commande prête')->getNode(0)->hasAttribute('disabled'));
        $cuisine->submitForm('Commande prête');
        $cuisine->followRedirect();
        self::assertStringContainsString('Prête à servir', $cuisine->getCrawler()->filter('main')->text());
        $fragment = $cuisine->request('GET', '/cuisine?fragment=1');
        self::assertSame(200, $cuisine->getResponse()->getStatusCode());
        $ticket = $fragment->filter('[data-kds-ticket][data-commande="'.$id.'"]');
        self::assertStringContainsString('Prête à servir', $ticket->text());
        self::assertSame('2', $ticket->filter('progress')->attr('value'));
        self::assertSame(0, $fragment->filter('main')->count());
        $b->request('GET', '/cuisine?fragment=1');
        self::assertSame(403, $b->getResponse()->getStatusCode());

        $page = $b->request('GET', $url);
        $jetonService = $page->filter('form[action="'.$servir.'"] input')->attr('value');

        for ($essai = 0; $essai < 2; ++$essai) {
            $b->request('POST', $servir, ['_token' => $jetonService]);
            $b->followRedirect();
            self::assertStringContainsString($essai === 0 ? 'Ligne servie.' : 'Cette ligne est déjà servie.', $b->getCrawler()->filter('main')->text());
            self::assertSame(6, (int) $this->db->fetchOne($sorties, [$ligne]));
        }
        self::assertSame(['SERVIE', 'SERVIE'], $this->db->fetchFirstColumn('SELECT statut_cuisine FROM plat_commande WHERE ligne_commande_id = ? ORDER BY id', [$ligne]));
        $couts = $this->db->fetchFirstColumn('SELECT cout_matiere_au_service FROM plat_commande WHERE ligne_commande_id = ? ORDER BY id', [$ligne]);
        self::assertCount(2, $couts);
        self::assertGreaterThan(0, (float) $couts[0]);
        self::assertSame($couts[0], $couts[1]);
    }

    public function testBackOfficeStockEtComptageInventaire(): void
    {
        $this->ouvrirEspace('gerant');
        $page = $this->client->request('GET', '/admin/stock');
        self::assertResponseIsSuccessful();
        self::assertCount(4, $page->filter('.suivi-kpis .gestion-stat'));
        $farine = (int) $this->db->fetchOne("SELECT id FROM article_stock WHERE nom = 'Farine'");
        $sel = (int) $this->db->fetchOne("SELECT id FROM article_stock WHERE nom = 'Sel'");
        $this->client->request('GET', '/admin/stock/'.$farine.'/mouvements');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Ajustement');

        $url = '/admin/inventaires/nouveau';
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $jeton = $page->filter('[data-comptage] input[name="_token"]')->attr('value');
        $date = $page->filter('#comptage-date')->attr('value');
        $saisie = [
            '_token' => $jeton, 'date' => $date, 'motif' => 'Vérification comptage',
            'comptage' => [
                $farine => ['selection' => '1', 'quantite' => '', 'observation' => 'À compter'],
                $sel => ['selection' => '1', 'quantite' => '0', 'observation' => 'Zéro constaté'],
            ],
        ];

        $this->client->request('POST', $url, ['action' => 'brouillon'] + array_replace($saisie, ['_token' => 'invalide']));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $url, ['action' => 'brouillon'] + $saisie);
        self::assertResponseStatusCodeSame(303);
        $fiche = $this->client->getResponse()->headers->get('Location');
        $id = (int) basename($fiche);
        self::assertSame([null, '0.000'], $this->db->fetchFirstColumn(
            'SELECT quantite_physique FROM ligne_inventaire WHERE inventaire_id = ? ORDER BY quantite_physique ASC', [$id],
        ));
        $page = $this->client->followRedirect();
        $saisie['_token'] = $page->filter('[data-comptage] input[name="_token"]')->attr('value');
        $this->client->request('POST', $fiche, ['action' => 'valider'] + $saisie);
        self::assertSelectorTextContains('[role="alert"]', 'Comptez tous les articles');
        self::assertSame('BROUILLON', $this->db->fetchOne('SELECT statut FROM inventaire WHERE id = ?', [$id]));

        $saisie['comptage'][$farine]['quantite'] = '4800';
        $this->client->request('POST', $fiche, ['action' => 'valider'] + $saisie);
        self::assertResponseRedirects($fiche, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Comptage validé en lecture seule');
        self::assertSame('VALIDE', $this->db->fetchOne('SELECT statut FROM inventaire WHERE id = ?', [$id]));
        self::assertSame(1, (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM mouvement_stock m JOIN ligne_inventaire l ON m.ligne_inventaire_id = l.id WHERE l.inventaire_id = ?', [$id],
        ));

        $serveur = $this->sessionIndependante('serveur@restaurant.example', $this->motDePasse, '/salle');
        $serveur->request('GET', '/admin/inventaires');
        self::assertSame(403, $serveur->getResponse()->getStatusCode());
    }

    public function testTableauDeBordAgregeLesPortionsServiesEtCompareLeDisponibleAuSeuil(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $serveur = $em->getRepository(Utilisateur::class)->findOneBy(['email' => 'serveur@restaurant.example']);
        $a = new Plat('Plat A du tableau', '45.00', new Recette());
        $b = new Plat('Plat B du tableau', '25.00', new Recette());
        $brouillon = new Plat('Plat brouillon du tableau', '100.00', new Recette());
        $menu = new Menu('Menu du tableau', '55.00', $a);
        $menu->ajouterPlat($b);
        $commande = new Commande(95, $serveur);
        $platSeul = $commande->ajouterLigne('45.00', plat: $a);
        $formule = $commande->ajouterLigne('55.00', menu: $menu);
        $portionSeule = $platSeul->ajouterPortion($a, '45.00');
        $portionA = $formule->ajouterPortion($a, '30.00');
        $portionB = $formule->ajouterPortion($b, '25.00');
        $date = new \DateTimeImmutable();
        $platSeul->marquerValidee();
        $formule->marquerValidee();
        $commande->marquerValidee();
        $portionSeule->marquerPrete();
        $portionA->marquerPrete();
        $portionB->marquerPrete();
        $platSeul->confirmerCuisine($date);
        $formule->confirmerCuisine($date);
        $portionSeule->marquerServie('15.00');
        $portionA->marquerServie('10.00');
        $portionB->marquerServie('8.00');
        $platSeul->marquerServie($date);
        $formule->marquerServie($date);
        $commande->marquerServieSiComplete();

        $sousSeuil = new ArticleStock('Test sous le seuil', TypeArticleStock::INGREDIENT, UniteReference::G);
        $egalite = new ArticleStock('Test au seuil exact', TypeArticleStock::INGREDIENT, UniteReference::G);
        $sansSeuil = new ArticleStock('Test sans seuil', TypeArticleStock::INGREDIENT, UniteReference::G);
        $sousSeuil->definirSeuilReapprovisionnement('1000');
        $egalite->definirSeuilReapprovisionnement('1000');
        $inventaire = new Inventaire($date, StatutInventaire::VALIDE);
        $stocks = [];
        foreach ([$sousSeuil, $egalite] as $article) {
            $ligne = $inventaire->ajouterLigne($article, '0', '1000');
            $stocks[] = new MouvementStock($article, $date, TypeMouvementStock::AJUSTEMENT_INVENTAIRE, '1000', ligneInventaire: $ligne);
        }

        $nonServie = new Commande(96, $serveur);
        $ligne = $nonServie->ajouterLigne('100.00', plat: $brouillon);
        $ligne->ajouterPortion($brouillon, '100.00');
        $enPreparation = new Commande(97, $serveur);
        $ligne = $enPreparation->ajouterLigne('45.00', plat: $a);
        $portionReservee = $ligne->ajouterPortion($a, '45.00');
        $ligne->marquerValidee();
        $enPreparation->marquerValidee();
        $reservation = new ReservationStock($portionReservee, $sousSeuil, '500', StatutReservationStock::ACTIVE);
        foreach ([$a, $b, $brouillon, $menu, $commande, $nonServie, $enPreparation, $reservation, $inventaire, $sousSeuil, $egalite, $sansSeuil, ...$stocks] as $objet) {
            $em->persist($objet);
        }
        $em->flush();

        $url = '/admin/tableau-de-bord';
        foreach (['serveur' => '/salle', 'cuisine' => '/cuisine'] as $role => $espace) {
            $client = $this->sessionIndependante($role.'@restaurant.example', $this->motDePasse, $espace);
            $client->request('GET', $url);
            self::assertSame(403, $client->getResponse()->getStatusCode());
        }
        $this->ouvrirEspace('gerant');
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $ventes = $page->filter('#dashboard-rentabilite tbody tr[data-rent-ligne]')->each(static fn ($row) => $row->filter('td')->each(static fn ($cell) => $cell->text()));
        self::assertSame([
            ['Plat A du tableau', 'Sans catégorie', '2', '75,00 DH', '25,00 DH', '50,00 DH', '25,00 DH', '66,67 %'],
            ['Plat B du tableau', 'Sans catégorie', '1', '25,00 DH', '8,00 DH', '17,00 DH', '17,00 DH', '68,00 %'],
        ], array_values(array_filter($ventes, static fn (array $vente): bool => str_ends_with($vente[0], 'du tableau'))));
        self::assertStringContainsString('100,00 DH', $page->filter('.dashboard-kpi')->eq(0)->text());
        self::assertStringContainsString('33,00 DH', $page->filter('.dashboard-kpi')->eq(1)->text());
        self::assertStringContainsString('67,00 DH', $page->filter('.dashboard-kpi')->eq(2)->text());
        self::assertStringContainsString('67,00 %', $page->filter('.dashboard-kpi')->eq(3)->text());
        self::assertStringContainsString('100,00 DH', $page->filter('.dashboard-kpi')->eq(5)->text());
        self::assertStringContainsString('Valorisation partielle', $page->filter('.dashboard-note')->last()->text());
        $ligneStock = $page->filter('#dashboard-stock tbody tr')->reduce(static fn ($row) => str_contains($row->text(), 'Test sous le seuil'));
        self::assertSame(['Test sous le seuil', '500 g', '1000 g', '500 g'], array_slice($ligneStock->filter('td')->each(static fn ($cell) => $cell->text()), 0, 4));
        self::assertStringNotContainsString('Test au seuil exact', $page->filter('#dashboard-stock')->text());
        self::assertStringNotContainsString('Test sans seuil', $page->filter('#dashboard-stock')->text());

        $hier = $date->modify('-1 day')->format('Y-m-d');
        $vide = $this->client->request('GET', $url.'?periode=personnalisee&debut='.$hier.'&fin='.$hier);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('0,00 DH', $vide->filter('.dashboard-kpi')->eq(0)->text());
        self::assertStringContainsString('Aucune vente', $vide->filter('.dashboard-vide')->first()->text());
        self::assertSame($page->filter('#dashboard-stock')->text(), $vide->filter('#dashboard-stock')->text());
        self::assertSame($page->filter('.dashboard-kpi')->last()->text(), $vide->filter('.dashboard-kpi')->last()->text());
    }

    public function testTableauDeBordSeuilModifiableDepuisLeFormulaireIngredient(): void
    {
        $this->ouvrirEspace('gerant');
        $this->client->request('GET', '/admin/ingredients/nouveau');
        $this->client->submitForm('Enregistrer', [
            'ingredient[nom]' => 'Ingrédient seuil formulaire',
            'ingredient[uniteReference]' => 'G',
            'ingredient[seuilReapprovisionnement]' => '-1',
        ]);
        self::assertResponseStatusCodeSame(422);
        $this->client->submitForm('Enregistrer', ['ingredient[seuilReapprovisionnement]' => '1000']);
        self::assertResponseRedirects('/admin/ingredients', 303);
        $id = $this->db->fetchOne("SELECT id FROM article_stock WHERE nom = 'Ingrédient seuil formulaire'");
        self::assertSame('1000.000', $this->db->fetchOne('SELECT seuil_reapprovisionnement FROM article_stock WHERE id = ?', [$id]));
        $this->client->request('GET', '/admin/ingredients/'.$id.'/modifier');
        $this->client->submitForm('Enregistrer', ['ingredient[seuilReapprovisionnement]' => '']);
        self::assertResponseRedirects('/admin/ingredients', 303);
        self::assertNull($this->db->fetchOne('SELECT seuil_reapprovisionnement FROM article_stock WHERE id = ?', [$id]));
    }

    private static function motsDePasseRefuses(): iterable
    {
        yield '1234' => '12 à 72 octets est requis';
        yield 'password1234' => 'Ce mot de passe est trop courant';
    }

    private function idCompte(string $email): int
    {
        return (int) $this->db->fetchOne('SELECT id FROM utilisateur WHERE email = ?', [$email]);
    }

    private function actionEmploye(int $id, string $action): void
    {
        $url = '/admin/utilisateurs/'.$id.'/'.$action;
        $page = $this->client->request('GET', '/admin/utilisateurs');
        $jeton = $page->filter('form[action="'.$url.'"] input[name="_token"]')->attr('value');
        $this->client->request('POST', $url, ['_token' => $jeton]);
    }

    private function sessionIndependante(string $email, string $motDePasse, string $espace): KernelBrowser
    {
        $client = new KernelBrowser(self::$kernel, ['REMOTE_ADDR' => '172.16.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $client->disableReboot();
        self::assertCount(0, $client->getCookieJar()->all());
        $this->soumettreDans($client, $email, $motDePasse);
        self::assertSame('/', parse_url((string) $client->getResponse()->headers->get('Location'), PHP_URL_PATH));
        $client->request('GET', $espace);
        self::assertSame(200, $client->getResponse()->getStatusCode());

        return $client;
    }

    private function soumettreDans(KernelBrowser $client, string $email, string $motDePasse): void
    {
        $page = $client->request('GET', '/login');
        $jeton = $page->filter('input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/login', ['_username' => $email, '_password' => $motDePasse, '_csrf_token' => $jeton]);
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
