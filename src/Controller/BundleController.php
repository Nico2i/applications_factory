<?php

namespace App\Controller;

use App\Entity\DepartmentBundle;
use App\Entity\Project;
use App\Form\DepartmentBundleType;
use App\Repository\DepartmentBundleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/bundles', name: 'bundle_')]
final class BundleController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(DepartmentBundleRepository $bundles): Response
    {
        return $this->render('bundle/index.html.twig', ['bundles' => $bundles->findBy([], ['name' => 'ASC'])]);
    }

    #[Route('/nouveau', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->form($request, new DepartmentBundle());
    }

    #[Route('/{id<\d+>}', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, DepartmentBundle $bundle): Response
    {
        return $this->form($request, $bundle);
    }

    #[Route('/{id<\d+>}/supprimer', name: 'delete', methods: ['POST'])]
    #[IsCsrfTokenValid('bundle')]
    public function delete(DepartmentBundle $bundle): Response
    {
        $used = $this->em->createQuery('SELECT COUNT(p) FROM '.Project::class.' p WHERE :bundle MEMBER OF p.bundles')->setParameter('bundle', $bundle)->getSingleScalarResult();
        if ($used > 0) {
            $this->addFlash('error', \sprintf('« %s » est utilisé par au moins un projet. Décochez « Proposé à la création d\'un projet » pour le retirer du formulaire.', $bundle->name));
        } else {
            $this->em->remove($bundle);
            $this->em->flush();
            $this->addFlash('success', \sprintf('Bundle « %s » supprimé.', $bundle->name));
        }

        return $this->redirectToRoute('bundle_index');
    }

    private function form(Request $request, DepartmentBundle $bundle): Response
    {
        $form = $this->createForm(DepartmentBundleType::class, $bundle)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($bundle);
            $this->em->flush();
            $this->addFlash('success', \sprintf('Bundle « %s » enregistré.', $bundle->name));

            return $this->redirectToRoute('bundle_index');
        }

        return $this->render('bundle/form.html.twig', ['form' => $form, 'bundle' => $bundle]);
    }
}
