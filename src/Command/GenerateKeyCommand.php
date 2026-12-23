<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('app:generate-key', 'Affiche une ligne APP_ENCRYPTION_KEY à copier dans .env.local')]
final class GenerateKeyCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('APP_ENCRYPTION_KEY='.base64_encode(sodium_crypto_secretbox_keygen()));

        return self::SUCCESS;
    }
}
