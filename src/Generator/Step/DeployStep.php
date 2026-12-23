<?php

namespace App\Generator\Step;

use App\Entity\DeploymentTarget;
use App\Entity\Project;
use App\Enum\DatabaseDriver;
use App\Enum\Environment;
use App\Enum\Frontend;
use App\Enum\SsoMode;
use App\Generator\Context;
use App\Generator\DatabaseUrl;
use App\Generator\EnvFile;
use App\Generator\GenerationException;
use App\Generator\SshClient;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Installe l'application complète, dépendances comprises : le serveur n'a besoin ni de Composer,
 * ni de Node.js, ni d'un accès à GitLab ou à Internet.
 */
#[AsTaggedItem(priority: 10)]
final readonly class DeployStep implements StepInterface
{
    private const MARKER = '.fabrique';

    public function __construct(private SshClient $ssh)
    {
    }

    public function plan(Project $project): array
    {
        $plan = [];
        foreach ($project->getTargets() as $target) {
            $plan['deploy_'.$target->getId()] = \sprintf('Installation sur %s', $target->server);
        }

        return $plan;
    }

    public function run(Context $context, string $key): void
    {
        $target = $context->project->getTargets()->findFirst(static fn (int $i, DeploymentTarget $t) => 'deploy_'.$t->getId() === $key)
            ?? throw new GenerationException('Ce serveur ne fait plus partie du projet.');

        $this->reserveDirectory($context, $target);
        $release = $this->buildRelease($context, $target);
        $this->upload($context, $target, $release);
        $this->configure($context, $target);
        $context->fs->remove($release);
    }

    /** Refuse d'écrire dans un dossier que ce projet n'a pas lui-même créé. */
    private function reserveDirectory(Context $context, DeploymentTarget $target): void
    {
        $dir = escapeshellarg($target->path());
        $marker = escapeshellarg($target->path().'/'.self::MARKER);
        $id = escapeshellarg('projet-'.$context->project->getId().'-'.$context->project->createdAt->getTimestamp());

        $answer = trim($this->remote($context, $target, <<<SH
            if [ -e $marker ] && [ "$(cat $marker)" = $id ]; then echo FABRIQUE_OK
            elif [ -e $dir ] && { [ ! -d $dir ] || [ -n "$(ls -A $dir)" ]; }; then echo FABRIQUE_OCCUPE
            else umask 022 && mkdir -p $dir && printf %s $id > $marker && echo FABRIQUE_OK
            fi
            SH));

        if (!str_ends_with($answer, 'FABRIQUE_OK')) {
            throw new GenerationException(str_ends_with($answer, 'FABRIQUE_OCCUPE')
                ? \sprintf('Le dossier %s existe déjà sur %s et n\'est pas vide. Rien n\'a été modifié.', $target->path(), $target->server->name)
                : \sprintf('Impossible de préparer le dossier %s sur %s.', $target->path(), $target->server->name));
        }
    }

    private function buildRelease(Context $context, DeploymentTarget $target): string
    {
        $release = \dirname($context->workspace).'/release-'.$target->getId();
        $context->fs->remove($release);
        $context->exec(['rsync', '-a', '--exclude=/node_modules', '--exclude=/var', '--exclude=/vendor', $context->workspace.'/', $release.'/']);

        $arguments = ['install', '--no-scripts', '--no-progress', '--ignore-platform-req=ext-*'];
        if (Environment::Dev !== $target->server->environment) {
            array_push($arguments, '--no-dev', '--optimize-autoloader');
        }
        $context->composer($arguments, $release);

        return $release;
    }

    private function upload(Context $context, DeploymentTarget $target, string $release): void
    {
        $command = ['rsync', '-rlptz', '--chmod=Dgo-w,Fgo-w', '--exclude=/var', '--exclude=/.env.local', '--exclude=/'.self::MARKER];
        if (Environment::Dev !== $target->server->environment) {
            $command[] = '--exclude=/.git';
        }
        $context->exec([...$command, '-e', $this->ssh->rsyncShell($target->server), $release.'/', $target->server->sshTarget().':'.$target->path().'/']);
    }

    private function configure(Context $context, DeploymentTarget $target): void
    {
        $server = $target->server;
        $dir = escapeshellarg($target->path());
        $console = escapeshellarg((string) $server->phpBinary).' bin/console';

        // Transmis par l'entrée standard : les secrets n'apparaissent pas dans la liste des processus.
        $this->remote($context, $target, "cd $dir && mkdir -p var && umask 077 && cat > .env.local", $this->envLocal($context->project, $target));

        $commands = ['umask 022', "cd $dir"];
        if (null !== $server->webUser) {
            $user = escapeshellarg($server->webUser);
            // Le serveur web lit la configuration et écrit dans var/ ; les fichiers créés plus tard héritent des droits.
            $commands[] = "setfacl -m u:$user:r .env.local";
            $commands[] = "setfacl -R -m u:$user:rwX -m u:$(id -un):rwX var";
            $commands[] = "setfacl -dR -m u:$user:rwX -m u:$(id -un):rwX var";
        }
        $commands[] = "$console cache:clear";
        $commands[] = "$console assets:install public";
        if (Frontend::Twig === $context->project->frontend && Environment::Dev !== $server->environment) {
            $commands[] = "$console asset-map:compile";
        }
        foreach (array_keys($context->project->connectionDrivers()) as $name) {
            $connection = $context->project->connectionFor((string) $name, $server->environment);
            if ($connection?->createIfMissing && DatabaseDriver::Sqlite !== $connection->driver) {
                $commands[] = "$console doctrine:database:create --if-not-exists --connection=".escapeshellarg((string) $name);
            }
        }
        $this->remote($context, $target, implode(' && ', $commands));

        $context->log(\sprintf('Application installée dans %s. Exemple de configuration %s : dossier deploy/ du dépôt.', $target->path(), $server->webServer));
    }

    private function envLocal(Project $project, DeploymentTarget $target): string
    {
        $values = [
            'APP_ENV' => $target->server->environment->appEnv(),
            'APP_SECRET' => bin2hex(random_bytes(16)),
        ];
        if (null !== $target->url) {
            $values['DEFAULT_URI'] = $target->url;
        }
        foreach (array_keys($project->connectionDrivers()) as $name) {
            $connection = $project->connectionFor((string) $name, $target->server->environment)
                ?? throw new GenerationException(\sprintf('La connexion « %s » n\'est pas décrite pour %s.', $name, $target->server->environment->label()));
            $values[DatabaseUrl::envName((string) $name)] = DatabaseUrl::build($connection);
        }
        if (SsoMode::Oidc === $project->sso) {
            $values['OIDC_CLIENT_SECRET'] = (string) $project->oidcClientSecret;
        }

        return EnvFile::render(EnvFile::parse($target->extraEnv) + $values);
    }

    private function remote(Context $context, DeploymentTarget $target, string $script, ?string $input = null): string
    {
        $context->log(\sprintf('[%s] %s', $target->server->name, $script));

        return $context->exec($this->ssh->command($target->server, $script), \dirname($context->workspace), input: $input, quiet: true);
    }
}
