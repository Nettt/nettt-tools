<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Envoyer;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Nettt\NetttTools\Enums\EnvironmentWriteResult;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Support\EnvFile;
use Nettt\NetttTools\Support\Vm06EnvoyerSetup;
use SensitiveParameter;

/**
 * Envoyer with the ENVOYER_API_TOKEN of a project. Temporary: only on a
 * Mac that is not logged in to the Nettt MCP. AGENTS.md lists what goes when this route does.
 */
final class DirectEnvoyerRoute implements EnvoyerRoute
{
    private const BASE_URL = 'https://envoyer.io/api';

    public function __construct(
        #[SensitiveParameter] private readonly string $token,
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
        string $branch,
        ?string $monitorUrl,
        GitProvider $provider,
    ): array {
        $payload = [
            'name' => $name,
            'provider' => $provider->value,
            'repository' => EnvoyerService::normalizeRepository($repository),
            'branch' => $branch,
            'type' => Vm06EnvoyerSetup::PROJECT_TYPE,
            'retain_deployments' => Vm06EnvoyerSetup::RETAIN_DEPLOYMENTS,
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

    /**
     * Envoyer replaces all settings on an update, so they are read first and sent
     * back. It reads and writes the composer settings under different names; a
     * missing one stops the update instead of silently falling back to a default.
     */
    public function updateProjectMonitor(int $projectId, string $monitorUrl): void
    {
        $project = $this->getProject($projectId);

        foreach (['name', 'retain_deployments', 'install_dependencies', 'install_dev_dependencies', 'quiet_composer'] as $field) {
            if (! isset($project[$field])) {
                throw EnvoyerApiException::withMessage(
                    'update project monitor',
                    "Envoyer did not return `{$field}`, so an update would reset it. Nothing was changed.",
                );
            }
        }

        $this->put("projects/{$projectId}", [
            'name' => $project['name'],
            'retain_deployments' => $project['retain_deployments'],
            'monitor' => $monitorUrl,
            'composer' => (bool) $project['install_dependencies'],
            'composer_dev' => (bool) $project['install_dev_dependencies'],
            'composer_quiet' => (bool) $project['quiet_composer'],
        ], 'update project monitor');
    }

    public function addServer(int $projectId, string $deploymentPath, string $phpVersion): array
    {
        $server = $this->post("projects/{$projectId}/servers", [
            'name' => Vm06EnvoyerSetup::SERVER_NAME,
            'connectAs' => Vm06EnvoyerSetup::SERVER_CONNECT_AS,
            'host' => Vm06EnvoyerSetup::SERVER_HOST,
            'port' => (string) Vm06EnvoyerSetup::SERVER_PORT,
            'phpVersion' => $phpVersion,
            'receivesCodeDeployments' => true,
            'deploymentPath' => $deploymentPath,
            'phpPath' => Vm06EnvoyerSetup::PHP_PATH,
            'composerPath' => Vm06EnvoyerSetup::COMPOSER_PATH,
        ], 'add server')['server'] ?? [];

        $this->assertId($server, 'add server');

        return $server;
    }

    public function listServers(int $projectId): array
    {
        return $this->getProject($projectId)['servers'] ?? [];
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

    /**
     * Change only the deployment path while preserving every other server
     * setting. Envoyer treats a server update as a full replace (same payload
     * as create), so any field that is not sent reverts to its default. We
     * therefore read the current server and re-send all of its values,
     * forcing the composer path to the expected default and filling an empty
     * PHP path.
     */
    public function updateServerDeploymentPath(int $projectId, int $serverId, string $newPath): void
    {
        $server = $this->getServer($projectId, $serverId);

        $this->put("projects/{$projectId}/servers/{$serverId}", [
            'name' => $server['name'],
            'connectAs' => $server['connect_as'],
            'host' => $server['ip_address'],
            'port' => $server['port'],
            'phpVersion' => $server['php_version'],
            'receivesCodeDeployments' => $server['receives_code_deployments'],
            'restartFpm' => $server['should_restart_fpm'],
            'phpPath' => Vm06EnvoyerSetup::hasPhpPath($server) ? $server['php_path'] : Vm06EnvoyerSetup::PHP_PATH,
            'composerPath' => Vm06EnvoyerSetup::COMPOSER_PATH,
            'deploymentPath' => $newPath,
        ], 'update server');
    }

    public function createDeploymentHooks(int $projectId, int $serverId): void
    {
        foreach (Vm06EnvoyerSetup::deploymentHooks() as $hook) {
            $this->post("projects/{$projectId}/hooks", [
                'name' => $hook['name'],
                'script' => $hook['script'],
                'runAs' => Vm06EnvoyerSetup::SERVER_CONNECT_AS,
                'actionId' => $hook['action_id'],
                'timing' => $hook['timing'],
                'servers' => [$serverId],
            ], "create deployment hook \"{$hook['name']}\"");
        }
    }

    /**
     * Envoyer itself has no preview, so this route writes without asking.
     */
    public function updateEnvironment(
        int $projectId,
        #[SensitiveParameter] string $key,
        #[SensitiveParameter] string $contents,
        array $serverIds,
        Closure $approve,
    ): EnvironmentWriteResult {
        $this->put("projects/{$projectId}/environment", [
            'key' => $key,
            'contents' => $contents,
            'servers' => $serverIds,
        ], 'update environment');

        return EnvironmentWriteResult::Written;
    }

    public function setEnvironmentValues(
        int $projectId,
        #[SensitiveParameter] string $key,
        #[SensitiveParameter] array $values,
        array $serverIds,
        Closure $approve,
    ): EnvironmentWriteResult {
        $current = $this->getEnvironment($projectId, $key);

        if ($current === '') {
            return EnvironmentWriteResult::NoEnvironment;
        }

        $updated = $current;

        foreach ($values as $name => $value) {
            $updated = EnvFile::set($updated, $name, $value);
        }

        return $updated === $current
            ? EnvironmentWriteResult::Unchanged
            : $this->updateEnvironment($projectId, $key, $updated, $serverIds, $approve);
    }

    public function getEnvironment(int $projectId, #[SensitiveParameter] string $key): string
    {
        $data = $this->send('fetch environment', isWrite: false, request: fn (): Response => $this->request()
            ->withBody(json_encode(['key' => $key], JSON_THROW_ON_ERROR), 'application/json')
            ->get(self::BASE_URL."/projects/{$projectId}/environment"));

        return (string) ($data['environment'] ?? '');
    }

    public function deploy(int $projectId, string $branch): array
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

    public function followDeployment(int $projectId, int $deploymentId): array
    {
        return $this->getDeployment($projectId, $deploymentId);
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

        $this->put("projects/{$projectId}/source", [
            'provider' => $provider,
            'repository' => EnvoyerService::normalizeRepository($project['plain_repository'] ?? $project['repository'] ?? ''),
            'branch' => $project['branch'] ?? 'main',
            'push_to_deploy' => true,
        ], 'update project source');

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
        $repository = strtolower(EnvoyerService::normalizeRepository($repository));
        $projects = $this->listProjects();

        foreach ($projects as $project) {
            if ($provider !== null && ($project['provider'] ?? null) !== $provider->value) {
                continue;
            }

            if (strtolower(EnvoyerService::normalizeRepository($project['plain_repository'] ?? '')) === $repository) {
                return $project;
            }
        }

        return null;
    }

    private function get(string $endpoint, string $action): array
    {
        return $this->send($action, isWrite: false, request: fn (): Response => $this->request()
            ->get(self::BASE_URL."/{$endpoint}"));
    }

    private function post(string $endpoint, array $data, string $action): array
    {
        return $this->send($action, isWrite: true, request: fn (): Response => $this->request()
            ->post(self::BASE_URL."/{$endpoint}", $data));
    }

    private function put(string $endpoint, #[SensitiveParameter] array $data, string $action): array
    {
        return $this->send($action, isWrite: true, request: fn (): Response => $this->request()
            ->put(self::BASE_URL."/{$endpoint}", $data));
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->token)->accept('application/json');
    }

    /**
     * @param  Closure(): Response  $request
     */
    private function send(string $action, bool $isWrite, Closure $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw $isWrite
                ? EnvoyerApiException::unknownOutcome($action, 'Envoyer did not answer in time or could not be reached.')
                : EnvoyerApiException::withMessage($action, 'Envoyer did not answer in time or could not be reached. Try again later.');
        }

        if ($isWrite && $response->serverError()) {
            throw EnvoyerApiException::unknownOutcome($action, "Envoyer gave no clear answer (HTTP {$response->status()}).", $response->status());
        }

        if ($response->failed()) {
            throw new EnvoyerApiException(
                action: $action,
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return $response->json() ?? [];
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
}
