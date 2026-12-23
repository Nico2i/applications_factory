<?php

namespace App\Entity;

use App\Doctrine\EncryptedStringType;
use App\Enum\DatabaseDriver;
use App\Enum\Environment;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Paramètres d'une connexion Doctrine pour un environnement donné.
 */
#[ORM\Entity]
class DatabaseConnection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'connections')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public ?Project $project = null;

    #[ORM\Column(length: 40)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z][a-z0-9_]*$/', message: 'Minuscules, chiffres et « _ » uniquement.')]
    public ?string $name = 'default';

    #[ORM\Column(length: 20, enumType: Environment::class)]
    #[Assert\NotNull]
    public ?Environment $environment = Environment::Dev;

    #[ORM\Column(length: 20, enumType: DatabaseDriver::class)]
    #[Assert\NotNull]
    public ?DatabaseDriver $driver = DatabaseDriver::Postgresql;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Regex('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', message: 'Nom d\'hôte ou adresse IP attendu.')]
    public ?string $host = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 65535)]
    public ?int $port = null;

    /** Nom de la base, ou du service pour Oracle ; nom du fichier pour SQLite. */
    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Za-z0-9_][A-Za-z0-9_.$-]*$/', message: 'Nom de base invalide.')]
    public ?string $databaseName = null;

    #[ORM\Column(length: 120, nullable: true)]
    public ?string $username = null;

    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    public ?string $password = null;

    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Regex('/^[0-9A-Za-z.-]+$/', message: 'Version invalide.')]
    public ?string $serverVersion = null;

    #[ORM\Column]
    public bool $createIfMissing = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    #[Assert\Callback]
    public function validateServerSettings(ExecutionContextInterface $context): void
    {
        if (null === $this->driver || DatabaseDriver::Sqlite === $this->driver) {
            return;
        }

        foreach (['host' => $this->host, 'username' => $this->username] as $field => $value) {
            if (null === $value || '' === $value) {
                $context->buildViolation('Ce champ est obligatoire pour {{ driver }}.')->setParameter('{{ driver }}', $this->driver->label())->atPath($field)->addViolation();
            }
        }
    }
}
