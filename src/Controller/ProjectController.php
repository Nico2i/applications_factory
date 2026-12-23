<?php

namespace App\Controller;

use App\Entity\GenerationRun;
use App\Entity\Project;
use App\Enum\ProjectState;
use App\Enum\RunStatus;
use App\Form\ProjectType;
use App\Generator\GenerationException;
use App\Generator\Generator;
use App\Generator\GitlabClient;
use App\Generator\RunLog;
use App\Message\RunGeneration;
use App\Repository\DepartmentBundleRepository;
use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Process\Process;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(name: 'project_')]
final class ProjectController extends AbstractController
{
    /** Étapes de l'assistant de création : libellé du menu, icône, titre, explication. */
    private const STEPS = [
        'identite' => ['Projet', 'folder-kanban', 'Présentez votre projet', 'Son nom et ses versions. Tout reste modifiable jusqu\'à la génération.'],
        'frontend' => ['Interface et options', 'app-window', 'Que doit contenir l\'application ?', 'Le type d\'interface et les briques Symfony à installer.'],
        'bundles' => ['Bundles', 'package', 'Bundles du département', 'Chaque bundle coché est installé et configuré.'],
        'sso' => ['Authentification', 'shield-check', 'Comment se connecte-t-on ?', 'Avec ou sans le SSO LemonLDAP.'],
        'bases' => ['Bases de données', 'database', 'Bases de données', 'Décrivez chaque connexion une fois par environnement. La première est la connexion par défaut.'],
        'serveurs' => ['Serveurs', 'server', 'Où installer l\'application ?', 'Elle est installée sur chaque serveur choisi, avec les bases de son environnement.'],
        'depot' => ['Dépôt GitLab', 'git-branch', 'Où ranger le code ?', 'Le dépôt est créé puis rempli pendant la génération.'],
        'relecture' => ['Relecture', 'clipboard-check', 'Tout est bon ?', 'Relisez vos choix avant d\'enregistrer ou de générer.'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Generator $generator,
        private readonly RunLog $runLog,
        private readonly GitlabClient $gitlab,
        private readonly MessageBusInterface $bus,
    ) {
    }

    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(ProjectRepository $projects, #[MapQueryParameter] ?string $etat = null): Response
    {
        $state = ProjectState::tryFrom((string) $etat);
        $all = $projects->findBy([], ['id' => 'DESC']);

        return $this->render('project/index.html.twig', [
            'all' => $all,
            'state' => $state,
            'projects' => null === $state ? $all : array_filter($all, static fn (Project $p) => $p->state() === $state),
        ]);
    }

    #[Route('/projets/nouveau', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, DepartmentBundleRepository $bundles): Response
    {
        $project = new Project();
        $project->gitlabEnabled = $this->gitlab->isConfigured();
        $project->createdBy = $this->getUser()?->getUserIdentifier();
        $project->bundles = new ArrayCollection($bundles->findBy(['enabled' => true, 'selectedByDefault' => true]));

        return $this->form($request, $project);
    }

    #[Route('/projets/{id<\d+>}/modifier', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Project $project): Response
    {
        if ($project->isLocked()) {
            $this->addFlash('error', 'Ce projet est déjà généré, ou en cours de génération : sa configuration ne change plus ici.');

            return $this->redirectToRoute('project_show', ['id' => $project->getId()]);
        }

        return $this->form($request, $project);
    }

    #[Route('/projets/{id<\d+>}', name: 'show', methods: ['GET'])]
    public function show(Project $project): Response
    {
        $run = $project->lastRun();

        return $this->render('project/show.html.twig', [
            'project' => $project,
            'run' => $run,
            'log' => $run ? $this->runLog->read($run) : '',
            'stale' => $run && $this->canAbandon($run),
            'plan' => $run ? null : $this->generator->plan($project),
            'downloadable' => $run && is_dir($this->runLog->workspace($run).'/.git'),
        ]);
    }

    #[Route('/projets/{id<\d+>}/generer', name: 'generate', methods: ['POST'])]
    #[IsCsrfTokenValid('project')]
    public function generate(Project $project): Response
    {
        if ($project->isLocked()) {
            $this->addFlash('error', 'Ce projet est déjà généré, ou en cours de génération.');
        } else {
            $this->launch(new GenerationRun($project, $this->generator->plan($project), $this->getUser()?->getUserIdentifier()));
        }

        return $this->redirectToRoute('project_show', ['id' => $project->getId()]);
    }

    #[Route('/generations/{id<\d+>}/reprendre', name: 'resume', methods: ['POST'])]
    #[IsCsrfTokenValid('project')]
    public function resume(GenerationRun $run): Response
    {
        if ($run->canResume()) {
            $run->status = RunStatus::Pending;
            $this->launch($run);
        } else {
            $this->addFlash('error', 'Cette génération ne peut pas être reprise.');
        }

        return $this->redirectToRoute('project_show', ['id' => $run->project->getId()]);
    }

    /** Débloque un projet dont le traitement n'a jamais démarré ou s'est interrompu. */
    #[Route('/generations/{id<\d+>}/abandonner', name: 'abandon', methods: ['POST'])]
    #[IsCsrfTokenValid('project')]
    public function abandon(GenerationRun $run): Response
    {
        if ($this->canAbandon($run)) {
            $run->status = RunStatus::Failed;
            $run->error = 'Génération abandonnée.';
            $run->finishedAt = new \DateTimeImmutable();
            $this->em->flush();
        }

        return $this->redirectToRoute('project_show', ['id' => $run->project->getId()]);
    }

    #[Route('/generations/{id<\d+>}/etat', name: 'run_status', methods: ['GET'])]
    public function status(GenerationRun $run): JsonResponse
    {
        return $this->json([
            'status' => $run->status->value,
            'finished' => $run->status->isFinished(),
            'steps' => array_column($run->steps, 'status'),
            'log' => $this->runLog->read($run),
        ]);
    }

    #[Route('/generations/{id<\d+>}/archive', name: 'download', methods: ['GET'])]
    public function download(GenerationRun $run): Response
    {
        $workspace = $this->runLog->workspace($run);
        if (!is_dir($workspace.'/.git')) {
            throw $this->createNotFoundException();
        }

        $file = (new Filesystem())->tempnam(sys_get_temp_dir(), 'fabrique_', '.zip');
        (new Process(['git', 'archive', '--format=zip', '--prefix='.$run->project->slug.'/', '--output='.$file, 'HEAD'], $workspace))->mustRun();

        return (new BinaryFileResponse($file, headers: ['Content-Type' => 'application/zip']))
            ->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $run->project->slug.'.zip')
            ->deleteFileAfterSend();
    }

    #[Route('/projets/{id<\d+>}/supprimer', name: 'delete', methods: ['POST'])]
    #[IsCsrfTokenValid('project')]
    public function delete(Project $project): Response
    {
        if (\in_array($project->lastRun()?->status, [RunStatus::Pending, RunStatus::Running], true)) {
            $this->addFlash('error', 'Attendez la fin de la génération pour supprimer ce projet.');

            return $this->redirectToRoute('project_show', ['id' => $project->getId()]);
        }

        foreach ($project->getRuns() as $run) {
            (new Filesystem())->remove($this->runLog->dir($run));
        }
        $this->em->remove($project);
        $this->em->flush();
        $this->addFlash('success', \sprintf('« %s » est retiré de la fabrique. Son dépôt GitLab et ses installations ne sont pas touchés.', $project->name));

        return $this->redirectToRoute('project_index');
    }

    private function form(Request $request, Project $project): Response
    {
        $form = $this->createForm(ProjectType::class, $project)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $project->updatedAt = new \DateTimeImmutable();
            $this->em->persist($project);
            $this->em->flush();

            if ($request->request->has('generate')) {
                $this->launch(new GenerationRun($project, $this->generator->plan($project), $this->getUser()?->getUserIdentifier()));
            } else {
                $this->addFlash('success', 'Configuration enregistrée. Rien n\'est encore créé.');
            }

            return $this->redirectToRoute('project_show', ['id' => $project->getId()]);
        }

        return $this->render('project/form.html.twig', ['form' => $form, 'project' => $project, 'steps' => self::STEPS, 'gitlab_configured' => $this->gitlab->isConfigured()]);
    }

    /** Groupes proposés à la saisie ; une panne de GitLab ne doit pas bloquer le formulaire. */
    #[Route('/gitlab/groupes', name: 'gitlab_groups', methods: ['GET'])]
    public function gitlabGroups(): JsonResponse
    {
        try {
            return $this->json($this->gitlab->isConfigured() ? $this->gitlab->groups() : []);
        } catch (GenerationException) {
            return $this->json([]);
        }
    }

    private function launch(GenerationRun $run): void
    {
        $this->em->persist($run);
        $this->em->flush();
        $this->bus->dispatch(new RunGeneration((int) $run->getId()));
    }

    private function canAbandon(GenerationRun $run): bool
    {
        return RunStatus::Pending === $run->status || (RunStatus::Running === $run->status && $this->runLog->isStale($run));
    }
}
