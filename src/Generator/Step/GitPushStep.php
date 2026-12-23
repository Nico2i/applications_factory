<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Generator\Context;
use App\Generator\GitlabClient;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 20)]
final readonly class GitPushStep implements StepInterface
{
    public function __construct(private GitlabClient $gitlab)
    {
    }

    public function plan(Project $project): array
    {
        return $project->gitlabEnabled ? ['push' => 'Envoi du code dans GitLab'] : [];
    }

    public function run(Context $context, string $key): void
    {
        $url = (string) $context->project->gitlabCloneUrl;
        $context->exec(['git', 'config', 'remote.origin.url', $url]);
        $context->exec(['git', 'config', 'remote.origin.fetch', '+refs/heads/*:refs/remotes/origin/*']);

        // Le jeton passe par l'environnement : ni la ligne de commande ni .git/config ne le contiennent.
        $header = 'Authorization: Basic '.base64_encode('oauth2:'.$this->gitlab->token());
        $context->addSecret($header);
        $context->exec(['git', 'push', '--set-upstream', 'origin', (string) $context->project->defaultBranch], env: [
            'GIT_CONFIG_COUNT' => '1',
            'GIT_CONFIG_KEY_0' => 'http.'.$this->gitlab->url().'/.extraHeader',
            'GIT_CONFIG_VALUE_0' => $header,
        ]);
    }
}
