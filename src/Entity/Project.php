<?php

namespace App\Entity;

use App\Doctrine\EncryptedStringType;
use App\Enum\DatabaseDriver;
use App\Enum\Frontend;
use App\Enum\ProjectOption;
use App\Enum\ProjectState;
use App\Enum\RunStatus;
use App\Enum\SsoMode;
use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[UniqueEntity('slug', message: 'Un projet utilise déjà cet identifiant.')]
class Project
{
    /** Version minimale de PHP exigée par chaque branche de Symfony. */
    public const SYMFONY_VERSIONS = ['7.4' => '8.2', '8.2' => '8.4', '6.4' => '8.1'];
    public const PHP_VERSIONS = ['8.2', '8.3', '8.4', '8.5'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[Assert\Regex('/^[^\x00-\x1F{}<>"\\\\]+$/u', message: 'Les caractères { } < > " et \\ ne sont pas acceptés.')]
    public ?string $name = null;

    /** Sert de chemin GitLab, de nom de paquet et de dossier sur les serveurs. */
    #[ORM\Column(length: 60, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 60)]
    #[Assert\Regex('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', message: 'Minuscules, chiffres et tirets, en commençant par une lettre.')]
    public ?string $slug = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 1000)]
    public ?string $description = null;

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: ['6.4', '7.4', '8.2'])]
    public string $symfonyVersion = '7.4';

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: self::PHP_VERSIONS)]
    public string $phpVersion = '8.3';

    #[ORM\Column(length: 5)]
    #[Assert\Regex('/^[a-z]{2}$/')]
    public string $locale = 'fr';

    #[ORM\Column(length: 60)]
    #[Assert\Timezone]
    public string $timezone = 'Europe/Paris';

    #[ORM\Column(length: 20, enumType: Frontend::class)]
    public Frontend $frontend = Frontend::Twig;

    #[ORM\Column(length: 20, enumType: SsoMode::class)]
    public SsoMode $sso = SsoMode::None;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Za-z][A-Za-z0-9-]*$/', message: 'Nom d\'en-tête invalide.')]
    public ?string $ssoHeader = 'Auth-User';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(requireTld: false, protocols: ['http', 'https'], message: 'Adresse http(s) attendue.')]
    #[Assert\Regex('/^[A-Za-z0-9:\/._~-]*$/', message: 'Adresse invalide.')]
    public ?string $oidcPortalUrl = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Regex('/^[A-Za-z0-9._~-]+$/', message: 'Identifiant client invalide.')]
    public ?string $oidcClientId = null;

    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    public ?string $oidcClientSecret = null;

    /** @var list<string> valeurs de ProjectOption */
    #[ORM\Column(type: 'json')]
    #[Assert\Choice(callback: 'optionValues', multiple: true)]
    public array $options = ['tests', 'quality', 'gitlab_ci'];

    /** Un paquet Composer par ligne, avec sa contrainte facultative. */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $extraPackages = null;

    #[ORM\Column]
    public bool $gitlabEnabled = true;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Regex('#^[A-Za-z0-9_][A-Za-z0-9_.-]*(/[A-Za-z0-9_][A-Za-z0-9_.-]*)*$#', message: 'Chemin de groupe attendu, par exemple dsi/applications.')]
    public ?string $gitlabGroup = null;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: ['private', 'internal'])]
    public string $gitlabVisibility = 'private';

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', message: 'Nom de branche invalide.')]
    public ?string $defaultBranch = 'main';

    #[ORM\Column(nullable: true)]
    public ?int $gitlabProjectId = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $gitlabUrl = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $gitlabCloneUrl = null;

    /** @var Collection<int, DepartmentBundle> */
    #[ORM\ManyToMany(targetEntity: DepartmentBundle::class)]
    public Collection $bundles;

    /** @var Collection<int, DatabaseConnection> */
    #[ORM\OneToMany(targetEntity: DatabaseConnection::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Assert\Valid]
    private Collection $connections;

    /** @var Collection<int, DeploymentTarget> */
    #[ORM\OneToMany(targetEntity: DeploymentTarget::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Assert\Valid]
    private Collection $targets;

    /** @var Collection<int, GenerationRun> */
    #[ORM\OneToMany(targetEntity: GenerationRun::class, mappedBy: 'project', cascade: ['remove'])]
    #[ORM\OrderBy(['id' => 'DESC'])]
    private Collection $runs;

    #[ORM\Column(length: 100, nullable: true)]
    public ?string $createdBy = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column]
    public \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->bundles = new ArrayCollection();
        $this->connections = new ArrayCollection();
        $this->targets = new ArrayCollection();
        $this->runs = new ArrayCollection();
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return Collection<int, DatabaseConnection> */
    public function getConnections(): Collection
    {
        return $this->connections;
    }

    public function addConnection(DatabaseConnection $connection): void
    {
        $connection->project = $this;
        $this->connections->add($connection);
    }

    public function removeConnection(DatabaseConnection $connection): void
    {
        $this->connections->removeElement($connection);
    }

    /** @return Collection<int, DeploymentTarget> */
    public function getTargets(): Collection
    {
        return $this->targets;
    }

    public function addTarget(DeploymentTarget $target): void
    {
        $target->project = $this;
        $this->targets->add($target);
    }

    public function removeTarget(DeploymentTarget $target): void
    {
        $this->targets->removeElement($target);
    }

    /** @return Collection<int, GenerationRun> */
    public function getRuns(): Collection
    {
        return $this->runs;
    }

    public function lastRun(): ?GenerationRun
    {
        return $this->runs->first() ?: null;
    }

    public function state(): ProjectState
    {
        return match ($this->lastRun()?->status) {
            null => ProjectState::Draft,
            RunStatus::Success => ProjectState::Delivered,
            RunStatus::Failed => ProjectState::Failed,
            default => ProjectState::Running,
        };
    }

    /** Une application livrée appartient à ses développeurs : la fabrique ne la réécrit plus. */
    public function isLocked(): bool
    {
        return $this->runs->exists(static fn (int $i, GenerationRun $run) => RunStatus::Failed !== $run->status);
    }

    public function has(ProjectOption $option): bool
    {
        return \in_array($option->value, $this->options, true);
    }

    /** @return list<string> */
    public static function optionValues(): array
    {
        return array_column(ProjectOption::cases(), 'value');
    }

    /**
     * Connexions déclarées, une par nom, dans l'ordre de saisie : la première est celle par défaut.
     *
     * @return array<string, DatabaseDriver>
     */
    public function connectionDrivers(): array
    {
        $drivers = [];
        foreach ($this->connections as $connection) {
            $drivers[(string) $connection->name] ??= $connection->driver;
        }

        return $drivers;
    }

    public function connectionFor(string $name, ?\App\Enum\Environment $environment): ?DatabaseConnection
    {
        return $this->connections->findFirst(static fn (int $i, DatabaseConnection $c) => $c->name === $name && $c->environment === $environment);
    }

    /** @return list<string> */
    public function extraPackageList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->extraPackages))));
    }

    #[Assert\Callback]
    public function validateConsistency(ExecutionContextInterface $context): void
    {
        $minimum = self::SYMFONY_VERSIONS[$this->symfonyVersion] ?? null;
        if (null !== $minimum && version_compare($this->phpVersion, $minimum, '<')) {
            $context->buildViolation('Symfony {{ symfony }} demande PHP {{ php }} ou plus.')->setParameters(['{{ symfony }}' => $this->symfonyVersion, '{{ php }}' => $minimum])->atPath('phpVersion')->addViolation();
        }

        if (SsoMode::Oidc === $this->sso) {
            foreach (['oidcPortalUrl', 'oidcClientId'] as $field) {
                if (null === $this->$field) {
                    $context->buildViolation('Ce champ est obligatoire avec OpenID Connect.')->atPath($field)->addViolation();
                }
            }
        }

        if ($this->gitlabEnabled && null === $this->gitlabGroup) {
            $context->buildViolation('Indiquez le groupe GitLab qui recevra le dépôt.')->atPath('gitlabGroup')->addViolation();
        }

        if ($this->has(ProjectOption::EasyAdmin) && $this->connections->isEmpty()) {
            $context->buildViolation('EasyAdmin demande au moins une base de données.')->atPath('options')->addViolation();
        }

        foreach ($this->extraPackageList() as $package) {
            if (!preg_match('#^[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*(:[0-9A-Za-z^~*.@<>=|,_-]+)?$#', $package)) {
                $context->buildViolation('Paquet invalide : « {{ package }} ». Format attendu : organisation/paquet ou organisation/paquet:^1.0.')->setParameter('{{ package }}', $package)->atPath('extraPackages')->addViolation();
            }
        }

        $this->validateConnections($context);
        $this->validateTargets($context);
    }

    private function validateConnections(ExecutionContextInterface $context): void
    {
        $seen = [];
        $drivers = $this->connectionDrivers();
        foreach ($this->connections as $i => $connection) {
            $key = $connection->name.'|'.$connection->environment?->value;
            if (isset($seen[$key])) {
                $context->buildViolation('Cette connexion est déjà décrite pour cet environnement.')->atPath("connections[$i].name")->addViolation();
            }
            $seen[$key] = true;

            if ($connection->driver !== $drivers[(string) $connection->name]) {
                $context->buildViolation('Une même connexion garde le même type de base dans tous les environnements.')->atPath("connections[$i].driver")->addViolation();
            }
        }
    }

    private function validateTargets(ExecutionContextInterface $context): void
    {
        $servers = [];
        foreach ($this->targets as $i => $target) {
            if (null === $server = $target->server) {
                continue;
            }
            if (\in_array($server, $servers, true)) {
                $context->buildViolation('Ce serveur est déjà choisi.')->atPath("targets[$i].server")->addViolation();
            }
            $servers[] = $server;

            foreach (array_keys($this->connectionDrivers()) as $name) {
                if (null === $this->connectionFor($name, $server->environment)) {
                    $context->buildViolation('La connexion « {{ name }} » n\'est pas décrite pour l\'environnement {{ env }}.')->setParameters(['{{ name }}' => $name, '{{ env }}' => $server->environment?->label()])->atPath("targets[$i].server")->addViolation();
                }
            }
        }
    }
}
