<?php

namespace App\Entity;

use App\Enum\Environment;
use App\Repository\ServerRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ServerRepository::class)]
#[UniqueEntity('name', message: 'Un serveur porte déjà ce nom.')]
class Server
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    public ?string $name = null;

    #[ORM\Column(length: 20, enumType: Environment::class)]
    #[Assert\NotNull]
    public ?Environment $environment = Environment::Recette;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Za-z0-9][A-Za-z0-9.-]*$/', message: 'Nom d\'hôte ou adresse IP attendu.')]
    public ?string $host = null;

    #[ORM\Column]
    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 65535)]
    public ?int $sshPort = 22;

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z_][a-z0-9_.-]*$/i', message: 'Nom d\'utilisateur invalide.')]
    public ?string $sshUser = null;

    /** Dossier qui reçoit les applications ; chacune y a son sous-dossier. */
    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Regex('#^(/[A-Za-z0-9_-][A-Za-z0-9._-]*)+$#', message: 'Chemin absolu attendu, sans espace ni « / » final.')]
    public ?string $basePath = '/var/www';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Regex('#^[A-Za-z0-9/][A-Za-z0-9._/-]*$#', message: 'Chemin de l\'exécutable PHP invalide.')]
    public ?string $phpBinary = 'php';

    /** Compte du serveur web, quand il diffère du compte SSH. */
    #[ORM\Column(length: 64, nullable: true)]
    #[Assert\Regex('/^[a-z_][a-z0-9_-]*$/i', message: 'Nom d\'utilisateur invalide.')]
    public ?string $webUser = 'www-data';

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: ['apache', 'nginx'])]
    public string $webServer = 'apache';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function sshTarget(): string
    {
        return $this->sshUser.'@'.$this->host;
    }

    public function __toString(): string
    {
        return \sprintf('%s (%s)', $this->name, $this->environment?->label());
    }
}
