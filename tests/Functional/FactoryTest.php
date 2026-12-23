<?php

namespace App\Tests\Functional;

use App\Entity\DepartmentBundle;
use App\Entity\GenerationRun;
use App\Entity\Project;
use App\Entity\Server;
use App\Entity\User;
use App\Enum\Environment;
use App\Enum\RunStatus;
use App\Generator\RunLog;
use App\Message\RunGeneration;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class FactoryTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Server $server;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        // Base jetable de .env.test, reconstruite par les migrations.
        (new Filesystem())->remove((string) $this->em->getConnection()->getParams()['path']);
        $migrate = new CommandTester((new Application(static::$kernel))->find('doctrine:migrations:migrate'));
        $migrate->execute([], ['interactive' => false]);
        $migrate->assertCommandIsSuccessful();

        $this->server = new Server();
        $this->server->name = 'Recette 1';
        $this->server->environment = Environment::Recette;
        $this->server->host = 'recette.example.org';
        $this->server->sshUser = 'deploy';
        $this->em->persist($this->server);
        $this->em->flush();
    }

    private function login(string ...$roles): void
    {
        $user = new User('testeur', $roles);
        $user->setPassword('x');
        $this->em->persist($user);
        $this->em->flush();
        $this->client->loginUser($user);
    }

    /** @param array<string, mixed> $overrides */
    private function submitProject(array $overrides, string $button = 'save'): void
    {
        $token = $this->client->request('GET', '/projets/nouveau')->filter('#project__token')->attr('value');
        $this->client->request('POST', '/projets/nouveau', [$button => '1', 'project' => array_replace([
            '_token' => $token, 'name' => 'Gestion des aides', 'slug' => 'gestion-aides', 'symfonyVersion' => '7.4', 'phpVersion' => '8.3',
            'locale' => 'fr', 'gitlabVisibility' => 'private', 'defaultBranch' => 'main', 'frontend' => 'vue', 'sso' => 'none', 'ssoHeader' => 'Auth-User',
        ], $overrides)]);
    }

    public function testEverythingRequiresLogin(): void
    {
        foreach (['/', '/projets/nouveau', '/serveurs', '/gitlab/groupes'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/connexion', message: $url);
        }
    }

    public function testAdministrationIsReservedToAdmins(): void
    {
        $this->login();
        foreach (['/serveurs', '/bundles', '/parametres'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testBundleCatalogueFeedsTheProjectForm(): void
    {
        $this->login('ROLE_ADMIN');
        $this->client->request('GET', '/bundles/nouveau');
        $this->client->submitForm('Enregistrer', [
            'department_bundle[name]' => 'Charte graphique',
            'department_bundle[package]' => 'exemple/charte-bundle',
            'department_bundle[configYaml]' => "charte:\n  - [",
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.has-error .error', 'YAML invalide');

        $this->client->submitForm('Enregistrer', ['department_bundle[configYaml]' => "charte:\n    theme: clair", 'department_bundle[selectedByDefault]' => '1']);
        self::assertResponseRedirects('/bundles');

        $crawler = $this->client->request('GET', '/projets/nouveau');
        self::assertCount(1, $crawler->filter('#bundles input[checked]'));
    }

    public function testSavingStoresAnEncryptedPasswordAndGeneratesNothing(): void
    {
        $this->login();
        $this->submitProject([
            'targets' => [['server' => $this->server->getId(), 'url' => 'https://aides.example.org', 'extraEnv' => '']],
            'connections' => [['name' => 'default', 'environment' => 'recette', 'driver' => 'mysql', 'host' => 'db', 'databaseName' => 'aides', 'username' => 'aides', 'password' => 'S3cret-de-base']],
        ]);
        self::assertResponseRedirects('/projets/1');

        $stored = $this->em->getConnection()->fetchOne('SELECT password FROM database_connection');
        self::assertNotEmpty($stored);
        self::assertStringNotContainsString('S3cret', $stored);
        $this->em->clear();
        self::assertSame('S3cret-de-base', $this->em->find(Project::class, 1)->getConnections()->first()->password);
        self::assertSame(0, $this->em->getRepository(GenerationRun::class)->count());

        $page = $this->client->request('GET', '/projets/1/modifier');
        self::assertStringNotContainsString('S3cret', (string) $this->client->getResponse()->getContent());

        // Un mot de passe laissé vide est conservé.
        $this->client->submit($page->selectButton('Enregistrer sans générer')->form(['project[name]' => 'Aides']));
        self::assertResponseRedirects('/projets/1');
        $this->em->clear();
        $project = $this->em->find(Project::class, 1);
        self::assertSame('Aides', $project->name);
        self::assertSame('S3cret-de-base', $project->getConnections()->first()->password);
    }

    public function testTheSubmenuFollowsTheSectionAndFiltersProjects(): void
    {
        $this->login('ROLE_ADMIN');
        $page = $this->client->request('GET', '/projets/nouveau');
        // Chaque étape du sous-menu doit mener à une section du formulaire.
        foreach ($page->filter('#submenu .wizard a')->extract(['href']) as $anchor) {
            self::assertCount(1, $page->filter('.step'.$anchor), $anchor);
        }

        $this->submitProject([]);
        $this->client->request('GET', '/?etat=brouillon');
        self::assertSelectorTextContains('.card h2', 'Gestion des aides');
        self::assertSelectorTextContains('#submenu [aria-current]', 'Brouillons');
        $this->client->request('GET', '/?etat=livre');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.card');

        $this->client->request('GET', '/serveurs?environnement=prod');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.card');
    }

    public function testAServerNeedsTheDatabasesOfItsEnvironment(): void
    {
        $this->login();
        $this->submitProject([
            'targets' => [['server' => $this->server->getId()]],
            'connections' => [['name' => 'default', 'environment' => 'prod', 'driver' => 'mysql', 'host' => 'db', 'databaseName' => 'aides', 'username' => 'aides']],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#serveurs .error', 'n\'est pas décrite pour l\'environnement Recette');
    }

    public function testRejectsInconsistentOrDangerousInput(): void
    {
        $this->login();
        $this->submitProject(['slug' => '../etc', 'symfonyVersion' => '8.2', 'extraPackages' => '--working-dir=/', 'sso' => 'oidc']);
        self::assertResponseStatusCodeSame(422);
        foreach (['Minuscules, chiffres et tirets', 'Symfony 8.2 demande PHP 8.4', 'Paquet invalide', 'obligatoire avec OpenID Connect'] as $message) {
            self::assertStringContainsString($message, html_entity_decode((string) $this->client->getResponse()->getContent()));
        }
    }

    public function testGenerationIsQueuedOnceAndLocksTheProject(): void
    {
        $this->login();
        $this->submitProject([], 'generate');
        self::assertResponseRedirects('/projets/1');

        $sent = static::getContainer()->get('messenger.transport.async')->getSent();
        self::assertCount(1, $sent);
        self::assertInstanceOf(RunGeneration::class, $sent[0]->getMessage());

        $this->client->request('GET', '/projets/1/modifier');
        self::assertResponseRedirects('/projets/1');
        $this->client->request('POST', '/projets/1/generer');
        self::assertSame(1, $this->em->getRepository(GenerationRun::class)->count());
    }

    public function testAFailedGenerationCanBeResumedUntilTheConfigurationChanges(): void
    {
        $this->login();
        $this->submitProject([], 'generate');
        $run = $this->em->getRepository(GenerationRun::class)->findOneBy([]);
        $run->status = RunStatus::Failed;
        $this->em->flush();

        $this->client->request('GET', '/projets/1');
        self::assertSelectorExists('form[action$="/reprendre"]');

        $run->project->updatedAt = new \DateTimeImmutable('+1 minute');
        $this->em->flush();
        $this->client->request('GET', '/projets/1');
        self::assertSelectorNotExists('form[action$="/reprendre"]');
        self::assertSelectorExists('form[action$="/generer"]');
    }

    public function testAUsedBundleCannotBeDeleted(): void
    {
        $this->login('ROLE_ADMIN');
        $bundle = new DepartmentBundle();
        $bundle->name = 'Charte';
        $bundle->package = 'exemple/charte-bundle';
        $this->em->persist($bundle);
        $this->em->flush();
        $this->submitProject(['bundles' => [$bundle->getId()]]);
        self::assertResponseRedirects('/projets/1');

        $this->client->request('GET', '/bundles');
        $this->client->submitForm('Supprimer');
        self::assertSame(1, $this->em->getRepository(DepartmentBundle::class)->count());
    }

    public function testDownloadsTheGeneratedCode(): void
    {
        $this->login();
        $this->submitProject([], 'generate');
        $run = $this->em->getRepository(GenerationRun::class)->findOneBy([]);
        $workspace = static::getContainer()->get(RunLog::class)->workspace($run);
        $fs = new Filesystem();
        $fs->remove(\dirname($workspace));
        $fs->dumpFile($workspace.'/README.md', 'Bonjour');
        foreach ([['init', '-q'], ['add', '-A'], ['-c', 'user.name=t', '-c', 'user.email=t@localhost', 'commit', '-qm', 'init']] as $arguments) {
            (new Process(['git', ...$arguments], $workspace))->mustRun();
        }

        $this->client->request('GET', '/generations/'.$run->getId().'/archive');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=gestion-aides.zip');
        self::assertStringStartsWith('PK', $this->client->getInternalResponse()->getContent());
        $fs->remove(\dirname($workspace));
    }
}
