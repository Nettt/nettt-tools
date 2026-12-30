<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Closure;
use Illuminate\Support\Sleep;
use Nettt\NetttTools\Enums\EnvironmentWriteResult;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Strategies\Envoyer\DirectEnvoyerRoute;
use Nettt\NetttTools\Strategies\Envoyer\EnvoyerRoute;
use Nettt\NetttTools\Strategies\Envoyer\McpEnvoyerRoute;
use Nettt\NetttTools\Support\EnvironmentChange;
use SensitiveParameter;

/**
 * Envoyer for the commands and skills. On a Mac that is logged in everything goes
 * through the Nettt MCP. Without a login the old ENVOYER_API_TOKEN still works for
 * now; see "Envoyer through the Nettt MCP" in AGENTS.md for how to remove that.
 */
final class EnvoyerService
{
    public const NO_ACCESS = 'You are not logged in to the Nettt MCP, through which Envoyer is reached. Log in once on this Mac with: php artisan nettt:mcp-login';

    public const LEGACY_NOTICE = 'Envoyer is reached with the ENVOYER_API_TOKEN of this project. That route will disappear. Log in once on this Mac with `php artisan nettt:mcp-login`, then remove ENVOYER_API_TOKEN from .env.';

    private const FAILED_DEPLOYMENT_STATUSES = ['error', 'failed', 'cancelled', 'canceled'];

    private const MAX_FAILED_DEPLOYMENT_POLLS = 3;

    private ?EnvoyerRoute $route = null;

    public function __construct(
        private readonly McpLogin $login,
        private readonly McpClient $client,
        #[SensitiveParameter] private readonly string $legacyToken = '',
    ) {}

    /**
     * Refreshes the login when needed, so a command that asks this first does not
     * stop halfway on an expired one.
     *
     * @throws EnvoyerApiException when the login is refused or the keychain cannot be read
     */
    public function isConfigured(): bool
    {
        return $this->findRoute() !== null;
    }

    public function usesLegacyToken(): bool
    {
        return $this->findRoute() instanceof DirectEnvoyerRoute;
    }

    public function listProjects(): array
    {
        return $this->route()->listProjects();
    }

    public function getProject(int $projectId): array
    {
        return $this->route()->getProject($projectId);
    }

    public function findProjectByDeploymentPath(string $path): ?array
    {
        return $this->route()->findProjectByDeploymentPath($path);
    }

    /**
     * Repository names are compared case-insensitively. With a provider, a
     * project on another provider never matches: after a move from Bitbucket to
     * GitHub the old Bitbucket project is a different repository.
     */
    public function findProjectByRepository(string $repository, ?GitProvider $provider = null): ?array
    {
        return $this->route()->findProjectByRepository($repository, $provider);
    }

    public function createProject(
        string $name,
        string $repository,
        string $branch = 'main',
        ?string $monitorUrl = null,
        GitProvider $provider = GitProvider::Bitbucket,
    ): array {
        return $this->route()->createProject($name, $repository, $branch, $monitorUrl, $provider);
    }

    public function updateProjectMonitor(int $projectId, string $monitorUrl): void
    {
        $this->route()->updateProjectMonitor($projectId, $monitorUrl);
    }

    public function enablePushToDeploy(int $projectId): void
    {
        $this->route()->enablePushToDeploy($projectId);
    }

    public function addServer(int $projectId, string $deploymentPath, string $phpVersion = 'php85'): array
    {
        return $this->route()->addServer($projectId, $deploymentPath, $phpVersion);
    }

    public function getServer(int $projectId, int $serverId): array
    {
        return $this->route()->getServer($projectId, $serverId);
    }

    public function findServerByDeploymentPath(int $projectId, string $deploymentPath): ?array
    {
        foreach ($this->route()->listServers($projectId) as $server) {
            if (rtrim($server['deployment_path'] ?? '', '/') === rtrim($deploymentPath, '/')) {
                return $server;
            }
        }

        return null;
    }

    public function getServerPublicKey(int $projectId, int $serverId): string
    {
        $publicKey = trim((string) ($this->getServer($projectId, $serverId)['public_key'] ?? ''));

        return $publicKey !== ''
            ? $publicKey
            : throw EnvoyerApiException::withMessage('get server SSH key', 'Envoyer returned no public key for this server.');
    }

    public function updateServerDeploymentPath(int $projectId, int $serverId, string $newPath): void
    {
        $this->route()->updateServerDeploymentPath($projectId, $serverId, $newPath);
    }

    public function refreshServerConnection(int $projectId, int $serverId): void
    {
        $this->route()->refreshServerConnection($projectId, $serverId);
    }

    public function createDeploymentHooks(int $projectId, int $serverId): void
    {
        $this->route()->createDeploymentHooks($projectId, $serverId);
    }

    public function getEnvironment(int $projectId, #[SensitiveParameter] string $key): string
    {
        return $this->route()->getEnvironment($projectId, $key);
    }

    /**
     * Without an approval callback (a script), a change of APP_KEY or a removed
     * key is refused.
     *
     * @param  list<int>  $serverIds
     * @param  (Closure(EnvironmentChange): bool)|null  $approve
     */
    public function updateEnvironment(
        int $projectId,
        #[SensitiveParameter] string $key,
        #[SensitiveParameter] string $contents,
        array $serverIds,
        ?Closure $approve = null,
    ): EnvironmentWriteResult {
        return $this->route()->updateEnvironment($projectId, $key, $contents, $serverIds, $approve ?? self::refuseWithoutPerson(...));
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<int>  $serverIds
     * @param  (Closure(EnvironmentChange): bool)|null  $approve
     */
    public function setEnvironmentValues(
        int $projectId,
        #[SensitiveParameter] string $key,
        #[SensitiveParameter] array $values,
        array $serverIds,
        ?Closure $approve = null,
    ): EnvironmentWriteResult {
        return $this->route()->setEnvironmentValues($projectId, $key, $values, $serverIds, $approve ?? self::refuseWithoutPerson(...));
    }

    public function deploy(int $projectId, string $branch = 'main'): array
    {
        return $this->route()->deploy($projectId, $branch);
    }

    public function listDeployments(int $projectId): array
    {
        return $this->route()->listDeployments($projectId);
    }

    public function getDeployment(int $projectId, int $deploymentId): array
    {
        return $this->route()->getDeployment($projectId, $deploymentId);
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
     * Envoyer does not always return the deployment it started, so the new
     * deployment is the newest one with a higher id than before.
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
                $deployment = $this->route()->followDeployment($projectId, $deploymentId) + ['id' => $deploymentId];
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
        return $deployment['is_successful'] ?? ($deployment['status'] ?? null) === 'finished';
    }

    public static function deploymentFailed(array $deployment): bool
    {
        return isset($deployment['has_ended'])
            ? $deployment['has_ended'] && ! self::deploymentFinished($deployment)
            : in_array($deployment['status'] ?? null, self::FAILED_DEPLOYMENT_STATUSES, true);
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

    /**
     * Resolved on first use, so a command that stops on its input never touches
     * the keychain. On a Mac with a login there is no way back to the old token:
     * a refused login stops here, and falling back after a failure could carry
     * out a write twice.
     */
    private function findRoute(): ?EnvoyerRoute
    {
        return $this->route ??= match (true) {
            $this->login->accessToken() !== null => new McpEnvoyerRoute($this->client),
            $this->legacyToken !== '' => new DirectEnvoyerRoute($this->legacyToken),
            default => null,
        };
    }

    private function route(): EnvoyerRoute
    {
        return $this->findRoute() ?? throw EnvoyerApiException::withMessage('reach Envoyer', self::NO_ACCESS);
    }

    private static function refuseWithoutPerson(EnvironmentChange $change): bool
    {
        if ($change->needsPerson()) {
            throw EnvoyerApiException::withMessage(
                'update environment',
                'nothing was written, because a person has to approve this. Changed: '
                    .(implode(', ', $change->changed) ?: '-').'. Removed: '.(implode(', ', $change->removed) ?: '-').'.',
            );
        }

        return true;
    }
}
