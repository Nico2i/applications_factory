<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Generator\Context;
use App\Generator\GitlabClient;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 30)]
final readonly class GitlabProjectStep implements StepInterface
{
    public function __construct(private GitlabClient $gitlab)
    {
    }

    public function plan(Project $project): array
    {
        return $project->gitlabEnabled ? ['gitlab' => 'Création du dépôt GitLab'] : [];
    }

    public function run(Context $context, string $key): void
    {
        $project = $context->project;
        if (null !== $project->gitlabProjectId) {
            $context->log('Dépôt déjà créé lors d\'une tentative précédente : '.$project->gitlabUrl);

            return;
        }

        $created = $this->gitlab->createProject($project);
        $project->gitlabProjectId = $created['id'];
        $project->gitlabUrl = $created['web_url'];
        $project->gitlabCloneUrl = $created['http_url_to_repo'];
        $context->log('Dépôt créé : '.$project->gitlabUrl);
    }
}
