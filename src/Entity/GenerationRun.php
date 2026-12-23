<?php

namespace App\Entity;

use App\Enum\RunStatus;
use App\Repository\GenerationRunRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une exécution de la génération : ses étapes et leur état permettent de reprendre après un échec.
 */
#[ORM\Entity(repositoryClass: GenerationRunRepository::class)]
class GenerationRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: RunStatus::class)]
    public RunStatus $status = RunStatus::Pending;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $error = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $finishedAt = null;

    /** @param list<array{key: string, label: string, status: string}> $steps */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'runs')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public Project $project,
        #[ORM\Column(type: 'json')]
        public array $steps,
        #[ORM\Column(length: 100, nullable: true)]
        public ?string $createdBy = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setStepStatus(int $index, string $status): void
    {
        $steps = $this->steps;
        $steps[$index]['status'] = $status;
        $this->steps = $steps;
    }

    /** Reprendre n'a de sens que si la configuration n'a pas changé depuis le lancement. */
    public function canResume(): bool
    {
        return RunStatus::Failed === $this->status
            && $this->project->lastRun() === $this
            && $this->project->updatedAt <= $this->createdAt;
    }
}
