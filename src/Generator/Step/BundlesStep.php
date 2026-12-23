<?php

namespace App\Generator\Step;

use App\Entity\DepartmentBundle;
use App\Entity\Project;
use App\Generator\Context;
use App\Generator\EnvFile;
use App\Generator\GenerationException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 80)]
final class BundlesStep implements StepInterface
{
    public function plan(Project $project): array
    {
        return $project->bundles->isEmpty() ? [] : ['bundles' => 'Installation des bundles du département'];
    }

    public function run(Context $context, string $key): void
    {
        $packages = [];
        foreach ($context->project->bundles as $bundle) {
            if (null !== $bundle->repositoryUrl) {
                $context->composer(['config', 'repositories.'.$bundle->fileKey(), (string) $bundle->repositoryType, $bundle->repositoryUrl]);
            }
            $packages[] = $bundle->package.':'.$bundle->constraint;
        }
        $context->composer([...PackagesStep::REQUIRE, ...$packages]);

        foreach ($context->project->bundles as $bundle) {
            $this->configure($context, $bundle);
        }
    }

    private function configure(Context $context, DepartmentBundle $bundle): void
    {
        if (null !== $class = $bundle->bundleClass) {
            $file = $context->read('config/bundles.php');
            // Flex a pu l'enregistrer lui-même.
            if (!str_contains($file, $class.'::class')) {
                $end = strrpos($file, '];');
                if (false === $end) {
                    throw new GenerationException('config/bundles.php a un format inattendu.');
                }
                $context->write('config/bundles.php', substr($file, 0, $end).'    '.$class."::class => ['all' => true],\n".substr($file, $end));
            }
        }
        if (null !== $bundle->configYaml) {
            $context->write('config/packages/'.$bundle->fileKey().'.yaml', rtrim($bundle->configYaml)."\n");
        }
        if (null !== $bundle->routesYaml) {
            $context->write('config/routes/'.$bundle->fileKey().'.yaml', rtrim($bundle->routesYaml)."\n");
        }
        if ([] !== $values = EnvFile::parse($bundle->envVars)) {
            $env = $context->read('.env');
            $marker = '###> '.$bundle->package.' ###';
            if (!str_contains($env, $marker)) {
                $context->write('.env', rtrim($env)."\n\n".$marker."\n".EnvFile::render($values).'###< '.$bundle->package." ###\n");
            }
        }
    }
}
