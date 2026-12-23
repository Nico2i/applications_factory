<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Enum\Frontend;
use App\Generator\Context;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Twig\Environment as Twig;

#[AsTaggedItem(priority: 60)]
final readonly class FrontendStep implements StepInterface
{
    public function __construct(private Twig $twig)
    {
    }

    public function plan(Project $project): array
    {
        return Frontend::Vue === $project->frontend ? ['frontend' => 'Mise en place et compilation de VueJS'] : [];
    }

    public function run(Context $context, string $key): void
    {
        $context->fs->remove($context->workspace.'/assets');
        foreach (['package.json' => 'package.json', 'vite.config.js' => 'vite.config.js', 'app.js' => 'assets/app.js', 'App.vue' => 'assets/App.vue', 'app.css' => 'assets/app.css'] as $template => $path) {
            $context->write($path, $this->twig->render('generated/vue/'.$template.'.twig', ['project' => $context->project]));
        }

        $context->exec(['npm', 'install', '--no-audit', '--no-fund'], env: ['NODE_ENV' => 'development']);
        $context->exec(['npm', 'run', 'build']);
    }
}
