<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand('app:user', 'Crée un compte, ou change le mot de passe et le rôle d\'un compte existant')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('identifiant', InputArgument::REQUIRED)
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Donne accès aux serveurs, au catalogue de bundles et aux paramètres')
            ->addOption('password-stdin', null, InputOption::VALUE_NONE, 'Lit le mot de passe sur l\'entrée standard');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $password = $input->getOption('password-stdin')
            ? rtrim((string) stream_get_contents(\STDIN), "\r\n")
            : (string) $io->askHidden('Mot de passe (12 caractères minimum)');

        if (mb_strlen($password) < 12) {
            $io->error('Le mot de passe doit compter au moins 12 caractères.');

            return self::FAILURE;
        }

        $username = $input->getArgument('identifiant');
        $user = $this->users->findOneBy(['username' => $username]) ?? new User($username);
        $user->setRoles($input->getOption('admin') ? ['ROLE_ADMIN'] : []);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        $io->success(\sprintf('Compte « %s » enregistré%s.', $username, $input->getOption('admin') ? ' avec le rôle administrateur' : ''));

        return self::SUCCESS;
    }
}
