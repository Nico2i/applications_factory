<?php

namespace App\Generator;

use App\Entity\GenerationRun;

/** Emplacement des fichiers d'une génération : journal et espace de travail. */
final readonly class RunLog
{
    private const STALE_AFTER = 1200;

    public function __construct(private string $runsDir)
    {
    }

    public function dir(GenerationRun $run): string
    {
        return $this->runsDir.'/'.$run->getId();
    }

    public function workspace(GenerationRun $run): string
    {
        return $this->dir($run).'/app';
    }

    public function append(GenerationRun $run, string $text): void
    {
        $dir = $this->dir($run);
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        file_put_contents($dir.'/journal.log', $text, \FILE_APPEND);
    }

    public function read(GenerationRun $run, int $maxBytes = 200_000): string
    {
        $file = $this->dir($run).'/journal.log';
        if (!is_file($file)) {
            return '';
        }
        $size = filesize($file);
        $text = (string) file_get_contents($file, offset: max(0, $size - $maxBytes));

        return mb_scrub($text, 'UTF-8');
    }

    /** Une génération sans aucune écriture depuis longtemps a perdu son worker. */
    public function isStale(GenerationRun $run): bool
    {
        $file = $this->dir($run).'/journal.log';
        clearstatcache(true, $file);
        $last = is_file($file) ? filemtime($file) : ($run->startedAt ?? $run->createdAt)->getTimestamp();

        return time() - $last > self::STALE_AFTER;
    }
}
