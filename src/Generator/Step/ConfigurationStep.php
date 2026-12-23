<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Enum\DatabaseDriver;
use App\Enum\Frontend;
use App\Enum\ProjectOption;
use App\Enum\SsoMode;
use App\Generator\Context;
use App\Generator\DatabaseUrl;
use App\Generator\EnvFile;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment as Twig;

#[AsTaggedItem(priority: 70)]
final readonly class ConfigurationStep implements StepInterface
{
    public function __construct(private Twig $twig)
    {
    }

    public function plan(Project $project): array
    {
        return ['configuration' => 'Configuration de l\'application'];
    }

    public function run(Context $context, string $key): void
    {
        $project = $context->project;

        $this->writeEnv($context);
        $this->writeLocale($context);
        if ([] !== $project->connectionDrivers()) {
            $this->writeDoctrine($context);
        }

        $this->render($context, 'HealthController.php', 'src/Controller/HealthController.php');
        if (SsoMode::None !== $project->sso) {
            $this->render($context, 'security.yaml', 'config/packages/security.yaml');
            $this->render($context, 'SsoUser.php', 'src/Security/SsoUser.php');
            $this->render($context, 'SsoUserProvider.php', 'src/Security/SsoUserProvider.php');
        }
        if (SsoMode::Oidc === $project->sso) {
            $this->render($context, 'drenso_oidc.yaml', 'config/packages/drenso_oidc.yaml');
            $this->render($context, 'LoginController.php', 'src/Controller/LoginController.php');
        }
        if (Frontend::None !== $project->frontend) {
            $this->render($context, 'HomeController.php', 'src/Controller/HomeController.php');
            $this->render($context, 'base.html.twig', 'templates/base.html.twig');
            $this->render($context, 'home.html.twig', 'templates/home/index.html.twig');
        }
        if ($project->has(ProjectOption::Tests)) {
            $this->render($context, 'SmokeTest.php', 'tests/SmokeTest.php');
        }
        if ($project->has(ProjectOption::Quality)) {
            $this->render($context, 'phpstan.neon', 'phpstan.dist.neon');
        }
        if ($project->has(ProjectOption::GitlabCi)) {
            $this->render($context, 'gitlab-ci.yml', '.gitlab-ci.yml');
        }
        foreach ($project->getTargets() as $target) {
            $server = $target->server;
            $this->render($context, 'vhost-'.$server->webServer.'.conf', \sprintf('deploy/%s-%s.conf', $server->webServer, $server->environment->value.'-'.$server->host), ['target' => $target]);
        }
        $this->render($context, 'README.md', 'README.md');
    }

    /** @param array<string, mixed> $variables */
    private function render(Context $context, string $template, string $path, array $variables = []): void
    {
        $context->write($path, $this->twig->render('generated/'.$template.'.twig', $variables + ['project' => $context->project]));
    }

    private function writeEnv(Context $context): void
    {
        $project = $context->project;
        $values = [];
        foreach ($project->connectionDrivers() as $name => $driver) {
            $version = $project->getConnections()->findFirst(static fn ($i, $c) => $c->name === $name)?->serverVersion;
            $database = DatabaseDriver::Sqlite === $driver ? $name.'.db' : str_replace('-', '_', (string) $project->slug);
            $values[DatabaseUrl::envName($name)] = DatabaseUrl::placeholder($driver, $database, $version);
        }
        if (SsoMode::Oidc === $project->sso) {
            $values['OIDC_WELL_KNOWN_URL'] = rtrim((string) $project->oidcPortalUrl, '/').'/.well-known/openid-configuration';
            $values['OIDC_CLIENT_ID'] = (string) $project->oidcClientId;
            $values['OIDC_CLIENT_SECRET'] = '';
        }

        // Les recettes Flex ont écrit leurs propres valeurs d'exemple pour ces variables.
        $env = $context->read('.env');
        foreach ([...array_keys($values), 'DATABASE_URL'] as $name) {
            $env = (string) preg_replace('/^(# )?'.$name.'=.*\R/m', '', $env);
        }
        $env = (string) preg_replace('/^###> fabrique ###.*?^###< fabrique ###\R/ms', '', $env);
        if ([] !== $values) {
            $env = rtrim($env)."\n\n###> fabrique ###\n# Valeurs d'exemple : les vraies se placent dans .env.local, jamais commité.\n".EnvFile::render($values)."###< fabrique ###\n";
        }
        $context->write('.env', $env);
    }

    private function writeLocale(Context $context): void
    {
        $project = $context->project;
        $context->write('config/packages/translation.yaml', Yaml::dump(['framework' => [
            'default_locale' => $project->locale,
            'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => [$project->locale]],
        ]], 6));
        if (Frontend::None !== $project->frontend) {
            $context->write('config/packages/twig.yaml', Yaml::dump([
                'twig' => ['file_name_pattern' => '*.twig', 'date' => ['timezone' => $project->timezone]],
                'when@test' => ['twig' => ['strict_variables' => true]],
            ], 6));
        }
    }

    private function writeDoctrine(Context $context): void
    {
        $drivers = $context->project->connectionDrivers();
        $default = array_key_first($drivers);
        $single = 1 === \count($drivers);
        $connections = $managers = $test = [];

        foreach ($drivers as $name => $driver) {
            // « resolve » interpréterait les % des mots de passe encodés : il est réservé au chemin SQLite.
            $processor = DatabaseDriver::Sqlite === $driver ? 'resolve:' : '';
            $connections[$name] = ['url' => '%env('.$processor.DatabaseUrl::envName($name).')%', 'profiling_collect_backtrace' => '%kernel.debug%'];
            $test[$name] = ['dbname_suffix' => '_test%env(default::TEST_TOKEN)%'];

            // Une seule connexion : l'arborescence Symfony habituelle. Plusieurs : un sous-dossier par base.
            $folder = $single ? '' : str_replace('_', '', ucwords((string) $name, '_'));
            $directory = 'src/Entity'.($single ? '' : '/'.$folder);
            $context->fs->mkdir($context->workspace.'/'.$directory);
            $context->write($directory.'/.gitignore', '');
            $managers[$name] = [
                'connection' => $name,
                'naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware',
                'mappings' => [$single ? 'App' : 'App'.$folder => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => '%kernel.project_dir%/'.$directory,
                    'prefix' => 'App\\Entity'.($single ? '' : '\\'.$folder),
                ]],
            ];
            if ($name === $default) {
                // Les entités fournies par les bundles vont dans la base par défaut.
                $managers[$name]['auto_mapping'] = true;
            }
        }

        $context->write('config/packages/doctrine.yaml', Yaml::dump([
            'doctrine' => [
                'dbal' => ['default_connection' => $default, 'connections' => $connections],
                'orm' => ['default_entity_manager' => $default, 'entity_managers' => $managers],
            ],
            'when@test' => ['doctrine' => ['dbal' => ['connections' => $test]]],
        ], 10));
    }
}
