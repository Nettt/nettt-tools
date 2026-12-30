<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Envoyer;

use Closure;
use Nettt\NetttTools\Enums\EnvironmentWriteResult;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Support\EnvironmentChange;

/**
 * How nettt-tools reaches Envoyer. Every method throws an EnvoyerApiException
 * when it fails, and never repeats a write by itself.
 */
interface EnvoyerRoute
{
    public function listProjects(): array;

    public function getProject(int $projectId): array;

    public function findProjectByDeploymentPath(string $path): ?array;

    public function findProjectByRepository(string $repository, ?GitProvider $provider = null): ?array;

    public function createProject(
        string $name,
        string $repository,
        string $branch,
        ?string $monitorUrl,
        GitProvider $provider,
    ): array;

    /**
     * Changes only the monitor URL; every other project setting stays as it is.
     */
    public function updateProjectMonitor(int $projectId, string $monitorUrl): void;

    public function enablePushToDeploy(int $projectId): void;

    public function listServers(int $projectId): array;

    public function getServer(int $projectId, int $serverId): array;

    public function addServer(int $projectId, string $deploymentPath, string $phpVersion): array;

    /**
     * Changes only the deployment path; every other server setting stays as it is.
     */
    public function updateServerDeploymentPath(int $projectId, int $serverId, string $newPath): void;

    public function refreshServerConnection(int $projectId, int $serverId): void;

    public function createDeploymentHooks(int $projectId, int $serverId): void;

    public function getEnvironment(int $projectId, string $key): string;

    /**
     * Replaces the whole environment.
     *
     * @param  list<int>  $serverIds
     * @param  Closure(EnvironmentChange): bool  $approve
     */
    public function updateEnvironment(int $projectId, string $key, string $contents, array $serverIds, Closure $approve): EnvironmentWriteResult;

    /**
     * Adds or changes single keys; all other keys stay as they are.
     *
     * @param  array<string, string>  $values
     * @param  list<int>  $serverIds
     * @param  Closure(EnvironmentChange): bool  $approve
     */
    public function setEnvironmentValues(int $projectId, string $key, array $values, array $serverIds, Closure $approve): EnvironmentWriteResult;

    /**
     * Returns the started deployment, or an empty array when Envoyer does not
     * show it yet.
     */
    public function deploy(int $projectId, string $branch): array;

    public function listDeployments(int $projectId): array;

    public function getDeployment(int $projectId, int $deploymentId): array;

    /**
     * One look at a running deployment, for a caller that polls.
     */
    public function followDeployment(int $projectId, int $deploymentId): array;
}
