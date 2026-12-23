<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Enum\ProjectOption;
use App\Generator\Context;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 50)]
final class VerifyStep implements StepInterface
{
    public function plan(Project $project): array
    {
        return ['verification' => 'Vérification de l\'application'];
    }

    public function run(Context $context, string $key): void
    {
        if (version_compare(\PHP_VERSION, $context->project->phpVersion, '<')) {
            $context->log(\sprintf('Vérification ignorée : elle demande PHP %s et la fabrique tourne avec PHP %s.', $context->project->phpVersion, \PHP_VERSION));

            return;
        }

        $console = [\PHP_BINARY, 'bin/console'];
        $context->exec([...$console, 'cache:clear']);
        $context->exec([...$console, 'lint:container']);
        $context->exec([...$console, 'lint:yaml', 'config', '--parse-tags']);
        if (is_dir($context->workspace.'/templates')) {
            $context->exec([...$console, 'lint:twig', 'templates']);
        }
        if ($context->project->has(ProjectOption::Tests)) {
            $context->exec([\PHP_BINARY, 'vendor/bin/phpunit', '--do-not-cache-result']);
            $context->fs->remove($context->workspace.'/.phpunit.cache');
        }
    }
}
