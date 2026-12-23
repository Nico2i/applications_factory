<?php

namespace App\Controller;

use App\Generator\GenerationException;
use App\Generator\GitlabClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Routing\Attribute\Route;

final class SettingsController extends AbstractController
{
    #[Route('/parametres', name: 'settings', methods: ['GET'])]
    public function __invoke(GitlabClient $gitlab, string $sshKeyPath): Response
    {
        $publicKey = '' !== $sshKeyPath && is_file($sshKeyPath.'.pub') ? trim((string) file_get_contents($sshKeyPath.'.pub')) : null;

        $user = $groups = $error = null;
        if ($gitlab->isConfigured()) {
            try {
                $user = $gitlab->currentUser();
                $groups = $gitlab->groups();
            } catch (GenerationException $e) {
                $error = $e->getMessage();
            }
        }

        $finder = new ExecutableFinder();
        $tools = [];
        foreach (['composer' => 'création des projets', 'git' => 'dépôts', 'npm' => 'projets VueJS', 'ssh' => 'serveurs', 'rsync' => 'serveurs'] as $tool => $use) {
            $tools[] = ['name' => $tool, 'use' => $use, 'path' => $finder->find($tool)];
        }

        return $this->render('settings.html.twig', ['gitlab' => $gitlab, 'gitlab_user' => $user, 'groups' => $groups, 'error' => $error, 'tools' => $tools, 'public_key' => $publicKey]);
    }
}
