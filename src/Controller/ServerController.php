<?php

namespace App\Controller;

use App\Entity\DeploymentTarget;
use App\Entity\Server;
use App\Enum\Environment;
use App\Form\ServerType;
use App\Generator\SshClient;
use App\Repository\ServerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/serveurs', name: 'server_')]
final class ServerController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(ServerRepository $servers, #[MapQueryParameter] ?string $environnement = null): Response
    {
        $environment = Environment::tryFrom((string) $environnement);

        return $this->render('server/index.html.twig', [
            'environment' => $environment,
            'servers' => $servers->findBy($environment ? ['environment' => $environment] : [], ['name' => 'ASC']),
        ]);
    }

    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->form($request, new Server());
    }

    #[Route('/{id<\d+>}', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Server $server): Response
    {
        return $this->form($request, $server);
    }

    #[Route('/{id<\d+>}/tester', name: 'test', methods: ['POST'])]
    #[IsCsrfTokenValid('server')]
    public function test(Server $server, SshClient $ssh): Response
    {
        $result = $ssh->test($server);
        $this->addFlash($result['ok'] ? 'success' : 'error', $server->name.' : '.$result['output']);

        return $this->redirectToRoute('server_index');
    }

    #[Route('/{id<\d+>}/supprimer', name: 'delete', methods: ['POST'])]
    #[IsCsrfTokenValid('server')]
    public function delete(Server $server): Response
    {
        if ($this->em->getRepository(DeploymentTarget::class)->count(['server' => $server]) > 0) {
            $this->addFlash('error', \sprintf('« %s » est utilisé par au moins un projet : il ne peut pas être supprimé.', $server->name));
        } else {
            $this->em->remove($server);
            $this->em->flush();
            $this->addFlash('success', \sprintf('Serveur « %s » supprimé.', $server->name));
        }

        return $this->redirectToRoute('server_index');
    }

    private function form(Request $request, Server $server): Response
    {
        $form = $this->createForm(ServerType::class, $server)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($server);
            $this->em->flush();
            $this->addFlash('success', \sprintf('Serveur « %s » enregistré.', $server->name));

            return $this->redirectToRoute('server_index');
        }

        return $this->render('server/form.html.twig', ['form' => $form, 'server' => $server]);
    }
}
