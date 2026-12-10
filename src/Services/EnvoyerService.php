<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;

final class EnvoyerService
{
    private const BASE_URL = 'https://envoyer.io/api';

    private const SERVER_NAME = 'VM06';

    /**
     * vm06's IPv4 address, not vm06.nettt.nl: the hostname has an AAAA record,
     * Envoyer then connects over IPv6, and vm06 only allows SSH over IPv4.
     */
    private const SERVER_HOST = '78.41.77.212';

    private const SERVER_PORT = '22222';

    private const SERVER_CONNECT_AS = 'nettt';

    private const COMPOSER_PATH = 'composer';

    private const PHP_PATH = 'php';

    private const FAILED_DEPLOYMENT_STATUSES = ['error', 'failed', 'cancelled', 'canceled'];

    private const MAX_FAILED_DEPLOYMENT_POLLS = 3;

    public function __construct(
        private readonly string $token,
    ) {}

    public function listProjects(): array
    {
        return $this->get('projects', 'list projects')['projects'];
    }

    public function getProject(int $projectId): array
    {
        return $this->get("projects/{$projectId}", 'get project')['project'];
    }

    public function createProject(
        string $name,
        string $repository,
        string $branch = 'main',
        ?string $monitorUrl = null,
        GitProvider $provider = GitProvider::Bitbucket,
    ): array {
        $payload = [
            'name' => $name,
            'provider' => $provider->value,
            'repository' => self::normalizeRepository($repository),
            'branch' => $branch,
            'type' => 'laravel-5',
            'retain_deployments' => 4,
            'composer' => true,
            'composer_dev' => true,
            'composer_quiet' => false,
        ];

        if ($monitorUrl !== null) {
            $payload['monitor'] = $monitorUrl;
        }

        $project = $this->post('projects', $payload, 'create project')['project'] ?? [];

        $this->assertId($project, 'create project');

        return $project;
    }

    public function updateProject(int $projectId, array $data): array
    {
        return $this->put("projects/{$projectId}", $data, 'update project')['project'];
    }

    /**
     * Change only the monitor URL while preserving every other updatable
     * project setting (deployment retention and composer flags), so a domain
     * change never silently resets them.
     */
    public function updateProjectMonitor(int $projectId, string $monitorUrl): array
    {
        $project = $this->getProject($projectId);

        return $this->updateProject($projectId, [
            'name' => $project['name'],
            'retain_deployments' => $project['retain_deployments'] ?? 4,
            'monitor' => $monitorUrl,
            'composer' => $project['composer'] ?? true,
            'composer_dev' => $project['composer_dev'] ?? true,
            'composer_quiet' => $project['composer_quiet'] ?? false,
        ]);
    }

    public function updateProjectSource(int $projectId, array $data): void
    {
        $this->put("projects/{$projectId}/source", $data, 'update project source');
    }

    public function addServer(int $projectId, string $deploymentPath, string $phpVersion = 'php85'): array
    {
        $server = $this->post("projects/{$projectId}/servers", [
            'name' => self::SERVER_NAME,
            'connectAs' => self::SERVER_CONNECT_AS,
            'host' => self::SERVER_HOST,
            'port' => self::SERVER_PORT,
            'phpVersion' => $phpVersion,
            'receivesCodeDeployments' => true,
            'deploymentPath' => $deploymentPath,
            'phpPath' => self::PHP_PATH,
            'composerPath' => self::COMPOSER_PATH,
        ], 'add server')['server'] ?? [];

        $this->assertId($server, 'add server');

        return $server;
    }

    public function findServerByDeploymentPath(int $projectId, string $deploymentPath): ?array
    {
        $project = $this->getProject($projectId);

        foreach ($project['servers'] ?? [] as $server) {
            if (rtrim($server['deployment_path'] ?? '', '/') === rtrim($deploymentPath, '/')) {
                return $server;
            }
        }

        return null;
    }

    public function getServerPublicKey(int $projectId, int $serverId): string
    {
        $server = $this->get(
            "projects/{$projectId}/servers/{$serverId}",
            'get server SSH key',
        )['server'];

        return trim($server['public_key']);
    }

    public function refreshServerConnection(int $projectId, int $serverId): void
    {
        $this->post(
            "projects/{$projectId}/servers/{$serverId}/refresh",
            [],
            'verify server connection',
        );
    }

    public function getServer(int $projectId, int $serverId): array
    {
        return $this->get(
            "projects/{$projectId}/servers/{$serverId}",
            'get server',
        )['server'];
    }

    public function updateServer(int $projectId, int $serverId, array $data): void
    {
        $this->put(
            "projects/{$projectId}/servers/{$serverId}",
            $data,
            'update server',
        );
    }

    /**
     * Change only the deployment path while preserving every other server
     * setting. Envoyer treats a server update as a full replace (same payload
     * as create), so any field that is not sent reverts to its default. We
     * therefore read the current server and re-send all of its values,
     * forcing the composer path to the expected default and filling an empty
     * PHP path (an empty one often makes Envoyer report "connection failed").
     */
    public function updateServerDeploymentPath(int $projectId, int $serverId, string $newPath): void
    {
        $server = $this->getServer($projectId, $serverId);

        $this->updateServer($projectId, $serverId, [
            'name' => $server['name'],
            'connectAs' => $server['connect_as'],
            'host' => $server['ip_address'],
            'port' => $server['port'],
            'phpVersion' => $server['php_version'],
            'receivesCodeDeployments' => $server['receives_code_deployments'],
            'restartFpm' => $server['should_restart_fpm'],
            'phpPath' => ($server['php_path'] ?? '') !== '' ? $server['php_path'] : self::PHP_PATH,
            'composerPath' => self::COMPOSER_PATH,
            'deploymentPath' => $newPath,
        ]);
    }

    public function createDeploymentHooks(int $projectId, int $serverId): void
    {
        $this->post("projects/{$projectId}/hooks", [
            'name' => 'Bash deploy',
            'script' => "cd {{ release }}\n\nphp artisan nettt:start --deploy",
            'runAs' => self::SERVER_CONNECT_AS,
            'actionId' => 2,
            'timing' => 'after',
            'servers' => [$serverId],
        ], 'create deployment hook "Bash deploy"');

        $this->post("projects/{$projectId}/hooks", [
            'name' => 'Invalidate and warm cache',
            'script' => "cd {{ release }}\n\nphp artisan nettt:start --optimize",
            'runAs' => self::SERVER_CONNECT_AS,
            'actionId' => 4,
            'timing' => 'after',
            'servers' => [$serverId],
        ], 'create deployment hook "Invalidate and warm cache"');
    }

    public function updateEnvironment(int $projectId, string $key, string $contents, array $serverIds): void
    {
        $this->put("projects/{$projectId}/environment", [
            'key' => $key,
            'contents' => $contents,
            'servers' => $serverIds,
        ], 'update environment');
    }

    public function getEnvironment(int $projectId, string $key): string
    {
        $response = Http::withToken($this->token)
            ->accept('application/json')
            ->withBody(json_encode(['key' => $key], JSON_THROW_ON_ERROR), 'application/json')
            ->get(self::BASE_URL."/projects/{$projectId}/environment");

        $data = $this->handleResponse($response, 'fetch environment');

        return (string) ($data['environment'] ?? '');
    }

    public function deploy(int $projectId, string $branch = 'main'): array
    {
        return $this->post(
            "projects/{$projectId}/deployments",
            ['from' => 'branch', 'branch' => $branch],
            'start deployment',
        )['deployment'] ?? [];
    }

    public function listDeployments(int $projectId): array
    {
        return $this->get("projects/{$projectId}/deployments", 'list deployments')['deployments'] ?? [];
    }

    public function getDeployment(int $projectId, int $deploymentId): array
    {
        return $this->get("projects/{$projectId}/deployments/{$deploymentId}", 'get deployment')['deployment'] ?? [];
    }

    public function latestDeployment(int $projectId): ?array
    {
        $latest = null;

        foreach ($this->listDeployments($projectId) as $deployment) {
            if (isset($deployment['id']) && ($latest === null || (int) $deployment['id'] > (int) $latest['id'])) {
                $latest = $deployment;
            }
        }

        return $latest;
    }

    /**
     * The deploy endpoint does not always return the deployment it started, so
     * the new deployment is the newest one with a higher id than before.
     */
    public function findDeploymentStartedAfter(int $projectId, ?int $previousId, int $attempts = 6, int $intervalSeconds = 5): ?array
    {
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $latest = $this->latestDeployment($projectId);

            if ($latest !== null && ($previousId === null || (int) $latest['id'] > $previousId)) {
                return $latest;
            }

            if ($attempt < $attempts) {
                Sleep::for($intervalSeconds)->seconds();
            }
        }

        return null;
    }

    /**
     * Poll a deployment until it reaches a terminal status or the timeout
     * passes, and return the deployment as last seen. Elapsed time is counted
     * in poll intervals, so a faked Sleep keeps tests instant. A few failed
     * polls in a row (Envoyer hiccup, rate limit) are retried before giving up.
     *
     * @param  (Closure(array, int): void)|null  $onPoll  Receives the deployment and the elapsed seconds.
     */
    public function waitForDeployment(
        int $projectId,
        int $deploymentId,
        int $timeoutSeconds,
        int $intervalSeconds = 10,
        ?Closure $onPoll = null,
    ): array {
        $elapsed = 0;
        $failedPolls = 0;
        $deployment = ['id' => $deploymentId];

        while (true) {
            try {
                $deployment = $this->getDeployment($projectId, $deploymentId) + ['id' => $deploymentId];
                $failedPolls = 0;

                if ($onPoll !== null) {
                    $onPoll($deployment, $elapsed);
                }

                if (self::deploymentFinished($deployment) || self::deploymentFailed($deployment)) {
                    return $deployment;
                }
            } catch (EnvoyerApiException $e) {
                if (++$failedPolls >= self::MAX_FAILED_DEPLOYMENT_POLLS) {
                    throw $e;
                }
            }

            if ($elapsed >= $timeoutSeconds) {
                return $deployment;
            }

            Sleep::for($intervalSeconds)->seconds();
            $elapsed += $intervalSeconds;
        }
    }

    public static function deploymentFinished(array $deployment): bool
    {
        return ($deployment['status'] ?? null) === 'finished';
    }

    public static function deploymentFailed(array $deployment): bool
    {
        return in_array($deployment['status'] ?? null, self::FAILED_DEPLOYMENT_STATUSES, true);
    }

    /**
     * The documented `PUT /projects/{id}/source` with `push_to_deploy` is what
     * switches push-to-deploy on; Envoyer then registers the push webhook on the
     * git provider itself. For GitHub the undocumented `POST deployment-hook`
     * answers 404 although the flag and the webhook are in place, so a GitHub
     * project is verified by reading the project back instead. Bitbucket keeps
     * the extra call it always made.
     */
    public function enablePushToDeploy(int $projectId): void
    {
        $project = $this->getProject($projectId);

        $provider = $project['provider']
            ?? GitProvider::fromRemote($project['repository'] ?? null)?->value
            ?? GitProvider::Bitbucket->value;

        $this->updateProjectSource($projectId, [
            'provider' => $provider,
            'repository' => self::normalizeRepository($project['plain_repository'] ?? $project['repository'] ?? ''),
            'branch' => $project['branch'] ?? 'main',
            'push_to_deploy' => true,
        ]);

        if ($provider !== GitProvider::GitHub->value) {
            $this->post(
                "projects/{$projectId}/deployment-hook",
                [],
                'enable push-to-deploy',
            );

            return;
        }

        if (! self::pushToDeployIsOn($this->getProject($projectId))) {
            throw new EnvoyerApiException(
                action: 'verify push-to-deploy',
                statusCode: 0,
                responseBody: 'push_to_deploy is still off after updating the project source.',
            );
        }
    }

    private static function pushToDeployIsOn(array $project): bool
    {
        return in_array($project['push_to_deploy'] ?? false, [true, 1, '1'], true);
    }

    public function findProjectByDeploymentPath(string $path): ?array
    {
        $projects = $this->listProjects();

        foreach ($projects as $project) {
            foreach ($project['servers'] as $server) {
                if (rtrim($server['deployment_path'], '/') === rtrim($path, '/')) {
                    return $project;
                }
            }
        }

        return null;
    }

    /**
     * Repository names are compared case-insensitively (GitHub and Bitbucket
     * both treat `Nettt/site` and `nettt/site` as the same repository). With a
     * provider, a project on another provider never matches: after a move from
     * Bitbucket to GitHub the old Bitbucket project is a different repository.
     */
    public function findProjectByRepository(string $repository, ?GitProvider $provider = null): ?array
    {
        $repository = strtolower(self::normalizeRepository($repository));
        $projects = $this->listProjects();

        foreach ($projects as $project) {
            if ($provider !== null && ($project['provider'] ?? null) !== $provider->value) {
                continue;
            }

            if (strtolower(self::normalizeRepository($project['plain_repository'] ?? '')) === $repository) {
                return $project;
            }
        }

        return null;
    }

    /**
     * Envoyer expects a repository as `owner/name` (see the API docs). A trailing
     * `.git` is accepted on create, but then the push-to-deploy webhook can't be
     * registered ("Error updating project webhooks"). SSH/HTTPS remotes, like the
     * `repository` field Envoyer itself returns, are reduced to `owner/name` too,
     * for GitHub (`git@github.com:Nettt/site.git`, `https://github.com/Nettt/site`)
     * and Bitbucket (`git@ssh.bitbucket.org:nettt/site.git`) alike.
     */
    public static function normalizeRepository(string $repository): string
    {
        $repository = rtrim(trim($repository), '/');

        if (str_ends_with($repository, '.git')) {
            $repository = substr($repository, 0, -4);
        }

        if (preg_match('#([^/:@]+/[^/:@]+)$#', $repository, $matches)) {
            return $matches[1];
        }

        return $repository;
    }

    private function get(string $endpoint, string $action): array
    {
        $response = Http::withToken($this->token)
            ->accept('application/json')
            ->get(self::BASE_URL."/{$endpoint}");

        return $this->handleResponse($response, $action);
    }

    private function post(string $endpoint, array $data, string $action): array
    {
        $response = Http::withToken($this->token)
            ->accept('application/json')
            ->post(self::BASE_URL."/{$endpoint}", $data);

        return $this->handleResponse($response, $action);
    }

    private function put(string $endpoint, array $data, string $action): array
    {
        $response = Http::withToken($this->token)
            ->accept('application/json')
            ->put(self::BASE_URL."/{$endpoint}", $data);

        return $this->handleResponse($response, $action);
    }

    private function assertId(array $resource, string $action): void
    {
        if (! isset($resource['id']) || ! is_int($resource['id'])) {
            throw new EnvoyerApiException(
                action: $action,
                statusCode: 0,
                responseBody: 'Response did not contain an integer id: '.json_encode($resource),
            );
        }
    }

    private function handleResponse(Response $response, string $action): array
    {
        if ($response->failed()) {
            throw new EnvoyerApiException(
                action: $action,
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return $response->json() ?? [];
    }
}
