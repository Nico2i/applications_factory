<?php

namespace App\Entity;

use App\Doctrine\EncryptedStringType;
use App\Generator\EnvFile;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
class DeploymentTarget
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'targets')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public ?Project $project = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Choisissez un serveur.')]
    public ?Server $server = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(requireTld: false, protocols: ['http', 'https'], message: 'Adresse http(s) attendue.')]
    #[Assert\Regex('/^[A-Za-z0-9:\/._~-]*$/', message: 'Adresse invalide.')]
    public ?string $url = null;

    /** Variables propres à ce serveur, écrites dans .env.local. Peut contenir des secrets. */
    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    public ?string $extraEnv = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function path(): string
    {
        return $this->server->basePath.'/'.$this->project->slug;
    }

    #[Assert\Callback]
    public function validateEnv(ExecutionContextInterface $context): void
    {
        if (null !== $line = EnvFile::firstInvalidLine($this->extraEnv)) {
            $context->buildViolation('Ligne invalide : « {{ line }} ». Format attendu : CLE=valeur.')->setParameter('{{ line }}', $line)->atPath('extraEnv')->addViolation();
        }
    }
}
