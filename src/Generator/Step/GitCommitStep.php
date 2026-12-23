<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Generator\Context;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 40)]
final class GitCommitStep implements StepInterface
{
    public function plan(Project $project): array
    {
        return ['git' => 'Premier commit Git'];
    }

    public function run(Context $context, string $key): void
    {
        $context->fs->remove($context->workspace.'/.git');
        $context->exec(['git', 'init', '--quiet', '--initial-branch='.$context->project->defaultBranch]);
        $context->exec(['git', 'add', '--all']);
        $context->exec([
            'git', '-c', 'user.name=Fabrique d\'applications', '-c', 'user.email=fabrique@localhost', '-c', 'commit.gpgsign=false',
            'commit', '--quiet', '--message', 'Création de '.$context->project->name,
        ]);
    }
}
