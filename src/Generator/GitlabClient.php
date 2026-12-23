<?php

namespace App\Generator;

use App\Entity\Project;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GitlabClient
{
    public function __construct(
        private HttpClientInterface $http,
        private string $gitlabUrl,
        #[\SensitiveParameter] private string $gitlabToken,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->gitlabUrl && '' !== $this->gitlabToken;
    }

    public function url(): string
    {
        return rtrim($this->gitlabUrl, '/');
    }

    public function token(): string
    {
        return $this->gitlabToken;
    }

    /** Hôte tel que Composer l'attend dans « gitlab-domains » et COMPOSER_AUTH. */
    public function host(): string
    {
        return (string) parse_url($this->url(), \PHP_URL_HOST);
    }

    /** @return array{username: string, name: string} */
    public function currentUser(): array
    {
        return $this->request('GET', '/user');
    }

    /** @return list<string> chemins complets des groupes où le jeton peut créer un projet */
    public function groups(): array
    {
        return array_column($this->request('GET', '/groups', ['query' => ['min_access_level' => 30, 'per_page' => 100, 'order_by' => 'path']]), 'full_path');
    }

    /** @return array{id: int, web_url: string, http_url_to_repo: string} */
    public function createProject(Project $project): array
    {
        $group = $this->request('GET', '/groups/'.rawurlencode((string) $project->gitlabGroup), ['query' => ['with_projects' => 'false']]);

        return $this->request('POST', '/projects', ['json' => [
            'name' => $project->name,
            'path' => $project->slug,
            'namespace_id' => $group['id'],
            'description' => (string) $project->description,
            'visibility' => $project->gitlabVisibility,
        ]]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
     */
    private function request(string $method, string $path, array $options = []): array
    {
        if (!$this->isConfigured()) {
            throw new GenerationException('GitLab n\'est pas configuré : renseignez GITLAB_URL et GITLAB_TOKEN dans .env.local.');
        }

        try {
            $response = $this->http->request($method, $this->url().'/api/v4'.$path, $options + ['headers' => ['PRIVATE-TOKEN' => $this->gitlabToken], 'timeout' => 20]);
            $status = $response->getStatusCode();
            $data = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface $e) {
            throw new GenerationException('GitLab ne répond pas : '.$e->getMessage(), previous: $e);
        }

        if ($status >= 300 || !\is_array($data)) {
            $detail = \is_array($data) ? ($data['message'] ?? $data['error_description'] ?? $data['error'] ?? '') : '';
            $detail = \is_string($detail) ? $detail : (string) json_encode($detail, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
            throw new GenerationException(match ($status) {
                401 => 'GitLab refuse le jeton : il est invalide ou expiré.',
                403 => 'Le jeton GitLab n\'a pas les droits nécessaires. '.$detail,
                404 => 'GitLab ne trouve pas cette ressource, ou le jeton n\'y a pas accès ('.rawurldecode($path).').',
                default => \sprintf('GitLab a répondu %d. %s', $status, $detail),
            });
        }

        return $data;
    }
}
