<?php

namespace App\Generator;

use App\Entity\GenerationRun;
use App\Entity\Project;
use App\Generator\Step\StepInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class Generator
{
    /** @param iterable<StepInterface> $steps triées par priorité */
    public function __construct(
        #[AutowireIterator('app.generation_step')]
        private iterable $steps,
        private RunLog $runLog,
        private GitlabClient $gitlab,
    ) {
    }

    /** @return list<array{key: string, label: string, status: string}> */
    public function plan(Project $project): array
    {
        $plan = [];
        foreach ($this->steps as $step) {
            foreach ($step->plan($project) as $key => $label) {
                $plan[] = ['key' => $key, 'label' => $label, 'status' => 'todo'];
            }
        }

        return $plan;
    }

    /** @param callable(): void $save enregistre l'avancement */
    public function run(GenerationRun $run, callable $save): void
    {
        $context = $this->createContext($run);

        foreach ($run->steps as $i => $planned) {
            if ('done' === $planned['status']) {
                continue;
            }

            $run->setStepStatus($i, 'running');
            $save();
            $context->log("\n=== ".$planned['label'].' ===');

            try {
                $this->stepFor($run->project, $planned['key'])->run($context, $planned['key']);
            } catch (\Throwable $e) {
                $run->setStepStatus($i, 'failed');
                $message = $context->mask($e->getMessage());
                $context->log('ÉCHEC : '.$message);

                throw new GenerationException($message);
            }

            $run->setStepStatus($i, 'done');
            $save();
        }

        // Les dépendances se réinstallent ; seul le dépôt Git est gardé pour le téléchargement.
        $context->fs->remove([$context->workspace.'/vendor', $context->workspace.'/node_modules', $context->workspace.'/var']);
        $context->log("\nTerminé.");
    }

    private function createContext(GenerationRun $run): Context
    {
        $context = new Context($run, $this->runLog);
        $context->addSecret($this->gitlab->token());
        $context->addSecret($run->project->oidcClientSecret);
        foreach ($run->project->getConnections() as $connection) {
            $context->addSecret($connection->password);
        }
        foreach ($run->project->getTargets() as $target) {
            foreach (EnvFile::parse($target->extraEnv) as $value) {
                \strlen($value) >= 8 && $context->addSecret($value);
            }
        }

        if ($this->gitlab->isConfigured()) {
            $context->composerEnv['COMPOSER_AUTH'] = (string) json_encode(['gitlab-token' => [$this->gitlab->host() => $this->gitlab->token()]]);
        }

        return $context;
    }

    private function stepFor(Project $project, string $key): StepInterface
    {
        foreach ($this->steps as $step) {
            if (isset($step->plan($project)[$key])) {
                return $step;
            }
        }

        throw new GenerationException(\sprintf('Étape inconnue : %s.', $key));
    }
}
