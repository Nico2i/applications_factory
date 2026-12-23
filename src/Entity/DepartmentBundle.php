<?php

namespace App\Entity;

use App\Generator\EnvFile;
use App\Repository\DepartmentBundleRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Bundle maison proposé à la création d'une application, administré depuis l'interface.
 */
#[ORM\Entity(repositoryClass: DepartmentBundleRepository::class)]
#[ORM\Table(name: 'department_bundle')]
#[UniqueEntity('package', message: 'Ce paquet est déjà au catalogue.')]
class DepartmentBundle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    public ?string $name = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $description = null;

    #[ORM\Column(length: 190, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$#', message: 'Format attendu : organisation/paquet.')]
    public ?string $package = null;

    #[ORM\Column(name: 'version_constraint', length: 60)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[0-9A-Za-z^~*.@<>=|, \/_-]+$/', message: 'Contrainte de version Composer invalide.')]
    public ?string $constraint = '*';

    /** Vide pour un paquet disponible sur Packagist. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: ['vcs', 'composer'])]
    public ?string $repositoryType = 'vcs';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Regex('#^(https?://|ssh://|git@)[^\s]+$#', message: 'Adresse http(s) ou git attendue.')]
    public ?string $repositoryUrl = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Regex('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)+$/', message: 'Nom de classe complet attendu, par exemple Mon\\Bundle\\MonBundle.')]
    public ?string $bundleClass = null;

    /** Contenu de config/packages/<paquet>.yaml */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $configYaml = null;

    /** Contenu de config/routes/<paquet>.yaml */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $routesYaml = null;

    /** Lignes CLE=valeur ajoutées au .env commité. */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $envVars = null;

    #[ORM\Column]
    public bool $enabled = true;

    #[ORM\Column]
    public bool $selectedByDefault = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function fileKey(): string
    {
        return str_replace(['/', '-', '.'], '_', (string) $this->package);
    }

    #[Assert\Callback]
    public function validateContents(ExecutionContextInterface $context): void
    {
        foreach (['configYaml', 'routesYaml'] as $field) {
            try {
                $parsed = Yaml::parse((string) $this->$field, Yaml::PARSE_CUSTOM_TAGS);
                if (null !== $parsed && !\is_array($parsed)) {
                    $context->buildViolation('Une structure YAML est attendue.')->atPath($field)->addViolation();
                }
            } catch (ParseException $e) {
                $context->buildViolation('YAML invalide : {{ error }}')->setParameter('{{ error }}', $e->getMessage())->atPath($field)->addViolation();
            }
        }

        if (null !== $line = EnvFile::firstInvalidLine($this->envVars)) {
            $context->buildViolation('Ligne invalide : « {{ line }} ». Format attendu : CLE=valeur.')->setParameter('{{ line }}', $line)->atPath('envVars')->addViolation();
        }

        if (null !== $this->repositoryUrl && null === $this->repositoryType) {
            $context->buildViolation('Précisez le type de dépôt.')->atPath('repositoryType')->addViolation();
        }
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
