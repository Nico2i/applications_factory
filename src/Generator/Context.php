<?php

namespace App\Generator;

use App\Entity\GenerationRun;
use App\Entity\Project;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Ce dont une étape a besoin : le projet, l'espace de travail, l'exécution de commandes et le journal.
 */
final class Context
{
    public readonly Project $project;
    public readonly string $workspace;
    public readonly Filesystem $fs;

    /** @var list<string> */
    private array $secrets = [];

    public function __construct(
        public readonly GenerationRun $run,
        private readonly RunLog $runLog,
    ) {
        $this->project = $run->project;
        $this->workspace = $runLog->workspace($run);
        $this->fs = new Filesystem();
    }

    /** Les valeurs déclarées ici sont remplacées par *** dans le journal et les erreurs. */
    public function addSecret(#[\SensitiveParameter] ?string $secret): void
    {
        // Masquer une valeur trop courte rendrait le journal illisible.
        if (null !== $secret && \strlen($secret) >= 4) {
            array_push($this->secrets, $secret, rawurlencode($secret));
            usort($this->secrets, static fn ($a, $b) => \strlen($b) <=> \strlen($a));
        }
    }

    public function mask(string $text): string
    {
        return str_replace($this->secrets, '***', $text);
    }

    public function log(string $message): void
    {
        $this->runLog->append($this->run, $this->mask($message)."\n");
    }

    public function write(string $path, string $content): void
    {
        $this->fs->dumpFile($this->workspace.'/'.$path, $content);
    }

    public function read(string $path): string
    {
        return is_file($this->workspace.'/'.$path) ? (string) file_get_contents($this->workspace.'/'.$path) : '';
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $env
     */
    public function exec(array $command, ?string $cwd = null, array $env = [], ?string $input = null, int $timeout = 900, bool $quiet = false): string
    {
        if (!$quiet) {
            $this->log('$ '.implode(' ', array_map(static fn ($a) => preg_match('/^[\w@%+=:,.\/^~*-]+$/', $a) ? $a : escapeshellarg($a), $command)));
        }

        $process = new Process($command, $cwd ?? $this->workspace, $env + self::cleanEnvironment(), $input, $timeout);
        $buffer = '';
        $process->run(function (string $type, string $chunk) use (&$buffer) {
            // Écriture ligne par ligne : un secret coupé entre deux blocs échapperait au masquage.
            $buffer .= $chunk;
            if (false !== $end = strrpos($buffer, "\n")) {
                $this->log(substr($buffer, 0, $end));
                $buffer = substr($buffer, $end + 1);
            }
        });
        if ('' !== $buffer) {
            $this->log($buffer);
        }

        if (!$process->isSuccessful()) {
            throw new GenerationException($this->mask(\sprintf('La commande « %s » a échoué (code %d). %s', basename($command[0]), $process->getExitCode(), self::summarize($command, $process))));
        }

        return $process->getOutput();
    }

    /**
     * Dernières lignes utiles de l'erreur, sans le rappel de syntaxe que Composer ajoute.
     *
     * @param list<string> $command
     */
    private static function summarize(array $command, Process $process): string
    {
        $lines = array_filter(
            array_map('trim', explode("\n", trim($process->getErrorOutput()) ?: $process->getOutput())),
            static fn (string $line) => '' !== $line && !str_starts_with($line, ($command[1] ?? '').' ['),
        );

        return mb_strimwidth(implode(' ', \array_slice($lines, -5)), 0, 800, '…');
    }

    /**
     * Les commandes lancées ne doivent pas hériter de la configuration ni des secrets de la fabrique,
     * qui prendraient le pas sur les fichiers .env de l'application générée.
     *
     * @return array<string, string|false>
     */
    private static function cleanEnvironment(): array
    {
        $env = ['COMPOSER_NO_INTERACTION' => '1', 'GIT_TERMINAL_PROMPT' => '0'];
        foreach (explode(',', (string) ($_SERVER['SYMFONY_DOTENV_VARS'] ?? '')) as $name) {
            if ('' !== $name) {
                $env[$name] = false;
            }
        }
        foreach (['APP_ENV', 'APP_DEBUG', 'APP_SECRET', 'APP_ENCRYPTION_KEY', 'GITLAB_TOKEN', 'DATABASE_URL', 'MESSENGER_TRANSPORT_DSN', 'SYMFONY_DOTENV_VARS', 'SYMFONY_DOTENV_PATH', 'SHELL_VERBOSITY'] as $name) {
            $env[$name] = false;
        }

        return $env;
    }

    /** @param list<string> $arguments */
    public function composer(array $arguments, ?string $cwd = null): void
    {
        $this->exec(['composer', ...$arguments, '--no-interaction', '--no-ansi'], $cwd, $this->composerEnv);
    }

    /** @var array<string, string> */
    public array $composerEnv = [];
}
