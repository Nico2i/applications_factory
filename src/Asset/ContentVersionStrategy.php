<?php

namespace App\Asset;

use Symfony\Component\Asset\VersionStrategy\VersionStrategyInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** L'adresse d'un fichier change avec son contenu : les navigateurs prennent la nouvelle version après une mise à jour. */
final class ContentVersionStrategy implements VersionStrategyInterface
{
    /** @var array<string, string> */
    private array $versions = [];

    public function __construct(#[Autowire('%kernel.project_dir%/public')] private readonly string $publicDir)
    {
    }

    public function getVersion(string $path): string
    {
        $file = $this->publicDir.'/'.ltrim($path, '/');

        return $this->versions[$path] ??= is_file($file) ? hash_file('crc32b', $file) : '';
    }

    public function applyVersion(string $path): string
    {
        $version = $this->getVersion($path);

        return '' === $version ? $path : $path.'?v='.$version;
    }
}
