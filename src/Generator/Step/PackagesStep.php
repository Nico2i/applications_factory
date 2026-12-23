<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Enum\Frontend;
use App\Enum\ProjectOption;
use App\Enum\SsoMode;
use App\Generator\Context;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 90)]
final class PackagesStep implements StepInterface
{
    /** Les extensions PHP utiles sont celles des serveurs, pas celles de la fabrique. */
    public const REQUIRE = ['require', '--no-scripts', '--ignore-platform-req=ext-*', '--with-all-dependencies'];

    public function plan(Project $project): array
    {
        return ['packages' => 'Installation des paquets Composer'];
    }

    public function run(Context $context, string $key): void
    {
        $context->composer([...self::REQUIRE, ...self::packages($context->project)]);
        $context->composer([...self::REQUIRE, '--dev', ...self::devPackages($context->project)]);
    }

    /** @return list<string> */
    public static function packages(Project $project): array
    {
        $orm = [] !== $project->connectionDrivers();
        $packages = ['symfony/monolog-bundle', 'symfony/security-bundle', 'symfony/translation', 'symfony/validator', 'symfony/twig-bundle', 'symfony/asset'];

        if ($orm) {
            $packages[] = 'symfony/orm-pack';
        }
        if (Frontend::Twig === $project->frontend) {
            array_push($packages, 'symfony/form', 'symfony/asset-mapper', 'twig/extra-bundle', 'twig/intl-extra');
        }
        if (Frontend::Vue === $project->frontend) {
            $packages[] = 'pentatrion/vite-bundle';
        }
        if (SsoMode::Oidc === $project->sso) {
            array_push($packages, 'drenso/symfony-oidc-bundle', 'symfony/http-client');
        }
        if ($project->has(ProjectOption::ApiPlatform)) {
            array_push($packages, 'api-platform/symfony', 'nelmio/cors-bundle');
            if ($orm) {
                $packages[] = 'api-platform/doctrine-orm';
            }
        }
        if ($project->has(ProjectOption::EasyAdmin)) {
            $packages[] = 'easycorp/easyadmin-bundle';
        }
        if ($project->has(ProjectOption::Mailer)) {
            $packages[] = 'symfony/mailer';
        }
        if ($project->has(ProjectOption::Messenger)) {
            $packages[] = 'symfony/messenger';
            if ($orm) {
                $packages[] = 'symfony/doctrine-messenger';
            }
        }

        return [...$packages, ...$project->extraPackageList()];
    }

    /** @return list<string> */
    private static function devPackages(Project $project): array
    {
        $packages = ['symfony/maker-bundle', 'symfony/web-profiler-bundle', 'symfony/debug-bundle'];
        if ($project->has(ProjectOption::Tests)) {
            array_push($packages, 'phpunit/phpunit', 'symfony/browser-kit', 'symfony/css-selector');
        }
        if ($project->has(ProjectOption::Quality)) {
            array_push($packages, 'phpstan/phpstan', 'friendsofphp/php-cs-fixer');
        }

        return $packages;
    }
}
