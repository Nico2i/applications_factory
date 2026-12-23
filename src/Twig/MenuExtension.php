<?php

namespace App\Twig;

use App\Entity\Project;
use App\Enum\ProjectState;
use App\Generator\GitlabClient;
use App\Repository\DepartmentBundleRepository;
use App\Repository\ProjectRepository;
use App\Repository\ServerRepository;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFunction;

/** Données des menus, communes à toutes les pages. */
final class MenuExtension extends AbstractExtension
{
    public function __construct(
        private readonly ProjectRepository $projects,
        private readonly ServerRepository $servers,
        private readonly DepartmentBundleRepository $bundles,
        private readonly GitlabClient $gitlab,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('menu_projects', fn (): array => $this->projects->findBy([], ['id' => 'DESC'])),
            new TwigFunction('menu_servers', fn (): array => $this->servers->findBy([], ['name' => 'ASC'])),
            new TwigFunction('menu_bundles', fn (): array => $this->bundles->findBy([], ['name' => 'ASC'])),
            new TwigFunction('count_by_state', $this->countByState(...)),
            new TwigFunction('gitlab_ready', $this->gitlab->isConfigured(...)),
            new TwigFunction('icon', self::icon(...)),
        ];
    }

    /**
     * @param list<Project> $projects
     *
     * @return array<string, int>
     */
    public function countByState(array $projects): array
    {
        $counts = array_fill_keys(array_column(ProjectState::cases(), 'value'), 0);
        foreach ($projects as $project) {
            ++$counts[$project->state()->value];
        }

        return $counts;
    }

    public static function icon(string $name): Markup
    {
        return new Markup(\sprintf('<svg class="icon" aria-hidden="true"><use href="/icons.svg#%s"/></svg>', htmlspecialchars($name)), 'UTF-8');
    }
}
