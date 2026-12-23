<?php

namespace App\Generator;

use App\Entity\Server;
use Symfony\Component\Process\Process;

/** Construit les lignes de commande SSH, sans jamais demander de mot de passe. */
final readonly class SshClient
{
    public function __construct(private string $sshKeyPath, private string $knownHostsFile)
    {
    }

    /** @return list<string> */
    public function options(Server $server): array
    {
        $dir = \dirname($this->knownHostsFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $options = [
            '-p', (string) $server->sshPort,
            '-o', 'BatchMode=yes',
            '-o', 'ConnectTimeout=10',
            // La clé d'un serveur est retenue au premier contact ; un changement ultérieur bloque la connexion.
            '-o', 'StrictHostKeyChecking=accept-new',
            '-o', 'UserKnownHostsFile='.$this->knownHostsFile,
        ];

        return '' === $this->sshKeyPath ? $options : [...$options, '-i', $this->sshKeyPath, '-o', 'IdentitiesOnly=yes'];
    }

    /** @return list<string> */
    public function command(Server $server, string $script): array
    {
        return ['ssh', ...$this->options($server), $server->sshTarget(), $script];
    }

    /** Valeur de l'option -e de rsync. */
    public function rsyncShell(Server $server): string
    {
        return implode(' ', array_map('escapeshellarg', ['ssh', ...$this->options($server)]));
    }

    /** @return array{ok: bool, output: string} */
    public function test(Server $server): array
    {
        $dir = escapeshellarg((string) $server->basePath);
        $script = \sprintf(
            '%s -r %s && command -v rsync >/dev/null || { echo "PHP ou rsync est introuvable."; exit 1; }; test -d %s && test -w %s || { echo "Le dossier "%s" n\'existe pas ou n\'est pas accessible en écriture."; exit 1; }',
            escapeshellarg((string) $server->phpBinary),
            escapeshellarg('echo "PHP ", PHP_VERSION, ", dossier accessible en écriture.\n";'),
            $dir, $dir, $dir,
        );
        if (null !== $server->webUser) {
            $script .= '; command -v setfacl >/dev/null || { echo "setfacl est introuvable : installez le paquet acl."; exit 1; }';
        }

        $process = new Process($this->command($server, $script), timeout: 30);
        try {
            $process->run();
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
            return ['ok' => false, 'output' => 'Le serveur n\'a pas répondu en 30 secondes.'];
        }

        return ['ok' => $process->isSuccessful(), 'output' => trim($process->getOutput() ?: $process->getErrorOutput())];
    }
}
