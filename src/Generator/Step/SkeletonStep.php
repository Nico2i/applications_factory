<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Generator\Context;
use App\Generator\GitlabClient;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 100)]
final readonly class SkeletonStep implements StepInterface
{
    public function __construct(private GitlabClient $gitlab, private string $composerVendor)
    {
    }

    public function plan(Project $project): array
    {
        return ['skeleton' => 'Création du squelette Symfony '.$project->symfonyVersion];
    }

    public function run(Context $context, string $key): void
    {
        $project = $context->project;
        $context->fs->remove($context->workspace);
        $context->fs->mkdir(\dirname($context->workspace));

        $context->composer(
            ['create-project', 'symfony/skeleton:'.$project->symfonyVersion.'.*', $context->workspace, '--no-install', '--no-scripts', '--ignore-platform-reqs'],
            \dirname($context->workspace),
        );

        $file = $context->workspace.'/composer.json';
        // En objets, pour que les sections vides restent des objets JSON.
        $composer = json_decode((string) file_get_contents($file), flags: \JSON_THROW_ON_ERROR);
        $composer->name = $this->composerVendor.'/'.$project->slug;
        $composer->description = $project->description ? trim((string) preg_replace('/\s+/', ' ', $project->description)) : (string) $project->name;
        // Le squelette est sous licence MIT ; l'application générée, elle, n'est pas publiée.
        $composer->license = 'proprietary';
        $context->fs->remove($context->workspace.'/LICENSE');
        // Les dépendances sont résolues pour le PHP des serveurs, pas pour celui de la fabrique.
        $composer->config->platform = ['php' => $project->phpVersion.'.5'];
        $composer->extra->symfony = ['allow-contrib' => true, 'docker' => false, 'require' => $project->symfonyVersion.'.*'];
        if ($this->gitlab->isConfigured()) {
            $composer->config->{'gitlab-domains'} = array_values(array_unique(['gitlab.com', $this->gitlab->host()]));
        }
        $context->write('composer.json', json_encode($composer, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n");

        // Installé dès maintenant pour que Flex, qui fixe la version de Symfony, soit actif à l'étape suivante.
        $context->composer(['install', '--no-scripts', '--ignore-platform-req=ext-*']);
    }
}
