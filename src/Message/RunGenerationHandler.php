<?php

namespace App\Message;

use App\Entity\GenerationRun;
use App\Enum\RunStatus;
use App\Generator\GenerationException;
use App\Generator\Generator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RunGenerationHandler
{
    public function __construct(private EntityManagerInterface $em, private Generator $generator)
    {
    }

    public function __invoke(RunGeneration $message): void
    {
        // Prise en charge atomique : un message distribué deux fois ne lance qu'une génération.
        $claimed = $this->em->createQuery('UPDATE '.GenerationRun::class.' r SET r.status = :running, r.startedAt = :now, r.finishedAt = NULL, r.error = NULL WHERE r.id = :id AND r.status = :pending')
            ->execute(['running' => RunStatus::Running, 'pending' => RunStatus::Pending, 'now' => new \DateTimeImmutable(), 'id' => $message->runId]);
        if (0 === $claimed) {
            return;
        }

        $this->em->clear();
        $run = $this->em->find(GenerationRun::class, $message->runId);

        try {
            $this->generator->run($run, $this->em->flush(...));
            $run->status = RunStatus::Success;
        } catch (GenerationException $e) {
            $run->status = RunStatus::Failed;
            $run->error = $e->getMessage();
        }

        $run->finishedAt = new \DateTimeImmutable();
        $this->em->flush();
    }
}
