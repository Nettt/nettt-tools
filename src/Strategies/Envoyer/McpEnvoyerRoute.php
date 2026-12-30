<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Envoyer;

use Closure;
use Nettt\NetttTools\Enums\EnvironmentWriteResult;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Services\McpClient;
use Nettt\NetttTools\Support\EnvironmentChange;
use Nettt\NetttTools\Support\Vm06EnvoyerSetup;
use SensitiveParameter;

/**
 * Envoyer through the Nettt MCP, which holds the only copy of the Envoyer key.
 */
final class McpEnvoyerRoute implements EnvoyerRoute
{
    public function __construct(
        private readonly McpClient $client,
    ) {}

    public function listProjects(): array
    {
        return $this->records($this->client->read('envoyer-list-projects-tool', [], 'list projects'), 'projects', 'list projects');
    }

    public function getProject(int $projectId): array
    {
        return $this->record(
            $this->client->read('envoyer-get-project-tool', ['project_id' => $projectId], 'get project'),
            'project',
            'get project',
        );
    }

    public function findProjectByDeploymentPath(string $path): ?array
    {
        return $this->findProject(['deployment_path' => $path]);
    }

    public function findProjectByRepository(string $repository, ?GitProvider $provider = null): ?array
    {
        return $this->findProject(array_filter([
            'repository' => EnvoyerService::normalizeRepository($repository),
            'provider' => $provider?->value,
        ]));
    }

    public function createProject(
        string $name,
        string $repository,
        string $branch,
        ?string $monitorUrl,
        GitProvider $provider,
    ): array {
        $answer = $this->client->write('envoyer-save-project-tool', [
            'name' => $name,
            'provider' => $provider->value,
            'repository' => EnvoyerService::normalizeRepository($repository),
            'branch' => $branch,
            'type' => Vm06EnvoyerSetup::PROJECT_TYPE,
            'retain_deployments' => Vm06EnvoyerSetup::RETAIN_DEPLOYMENTS,
            'composer' => true,
            'composer_dev' => true,
            'composer_quiet' => false,
            ...$monitorUrl === null ? [] : ['monitor' => $monitorUrl],
        ], 'create project');

        return $this->created($answer, 'project', 'create project');
    }

    public function updateProjectMonitor(int $projectId, string $monitorUrl): void
    {
        $this->client->write('envoyer-save-project-tool', [
            'project_id' => $projectId,
            'monitor' => $monitorUrl,
        ], 'update project monitor');
    }

    public function enablePushToDeploy(int $projectId): void
    {
        $answer = $this->client->write('envoyer-update-source-tool', [
            'project_id' => $projectId,
            'push_to_deploy' => true,
        ], 'enable push-to-deploy');

        if (($answer['is_push_to_deploy_as_requested'] ?? null) === true) {
            return;
        }

        $problem = $answer['push_to_deploy_problem'] ?? null;

        throw EnvoyerApiException::withMessage(
            'enable push-to-deploy',
            is_string($problem) ? $problem : 'push_to_deploy is still off after updating the project source.',
        );
    }

    public function listServers(int $projectId): array
    {
        return $this->section($projectId, 'servers', 'list servers');
    }

    public function getServer(int $projectId, int $serverId): array
    {
        return $this->sectionRecord($projectId, 'servers', $serverId, 'server', 'get server');
    }

    public function addServer(int $projectId, string $deploymentPath, string $phpVersion): array
    {
        $answer = $this->client->write('envoyer-save-server-tool', [
            'project_id' => $projectId,
            'name' => Vm06EnvoyerSetup::SERVER_NAME,
            'connect_as' => Vm06EnvoyerSetup::SERVER_CONNECT_AS,
            'host' => Vm06EnvoyerSetup::SERVER_HOST,
            'port' => Vm06EnvoyerSetup::SERVER_PORT,
            'php_version' => $phpVersion,
            'deployment_path' => $deploymentPath,
            'receives_code_deployments' => true,
            'php_path' => Vm06EnvoyerSetup::PHP_PATH,
            'composer_path' => Vm06EnvoyerSetup::COMPOSER_PATH,
        ], 'add server');

        return $this->created($answer, 'server', 'add server');
    }

    /**
     * The MCP keeps every setting that is left out, so the PHP path is only sent
     * when the server has none.
     */
    public function updateServerDeploymentPath(int $projectId, int $serverId, string $newPath): void
    {
        $server = $this->getServer($projectId, $serverId);

        $this->client->write('envoyer-save-server-tool', [
            'project_id' => $projectId,
            'server_id' => $serverId,
            'deployment_path' => $newPath,
            'composer_path' => Vm06EnvoyerSetup::COMPOSER_PATH,
            ...Vm06EnvoyerSetup::hasPhpPath($server) ? [] : ['php_path' => Vm06EnvoyerSetup::PHP_PATH],
        ], 'update server');
    }

    public function refreshServerConnection(int $projectId, int $serverId): void
    {
        $this->client->write('envoyer-refresh-server-tool', [
            'project_id' => $projectId,
            'server_id' => $serverId,
        ], 'verify server connection');
    }

    /**
     * Skips a hook this server already has, so a run that stopped between the
     * two hooks can be repeated without running one of them twice per deployment.
     */
    public function createDeploymentHooks(int $projectId, int $serverId): void
    {
        $existingNames = $this->hookNamesOfServer($projectId, $serverId);

        foreach (Vm06EnvoyerSetup::deploymentHooks() as $hook) {
            if (in_array($hook['name'], $existingNames, true)) {
                continue;
            }

            $this->client->write('envoyer-save-hook-tool', [
                'project_id' => $projectId,
                ...$hook,
                'run_as' => Vm06EnvoyerSetup::SERVER_CONNECT_AS,
                'server_ids' => [$serverId],
            ], "create deployment hook \"{$hook['name']}\"");
        }
    }

    public function getEnvironment(int $projectId, #[SensitiveParameter] string $key): string
    {
        $answer = $this->client->read('envoyer-read-environment-tool', [
            'project_id' => $projectId,
            'encryption_key' => $key,
            'include_values' => true,
        ], 'fetch environment');

        return (string) ($answer['contents'] ?? '');
    }

    /**
     * Removing keys is allowed in the request because the approval sees their
     * names first; without it the MCP would refuse before showing the rest.
     */
    public function updateEnvironment(
        int $projectId,
        #[SensitiveParameter] string $key,
        #[SensitiveParameter] string $contents,
        array $serverIds,
        Closure $approve,
    ): EnvironmentWriteResult {
        return $this->writeEnvironment([
            'project_id' => $projectId,
            'encryption_key' => $key,
            'env_contents' => $contents,
            'allow_removing_keys' => true,
            'server_ids' => $serverIds,
        ], $approve);
    }

    /**
     * The servers are left out: the environment then stays on every server that
     * has it now. A project without an environment is left alone, because a new
     * file with only these keys would replace the complete .env on the server.
     */
    public function setEnvironmentValues(
        int $projectId,
        #[SensitiveParameter] string $key,
        #[SensitiveParameter] array $values,
        array $serverIds,
        Closure $approve,
    ): EnvironmentWriteResult {
        $current = $this->client->read('envoyer-read-environment-tool', [
            'project_id' => $projectId,
            'encryption_key' => $key,
        ], 'read environment');

        if (($current['has_environment'] ?? null) !== true) {
            return EnvironmentWriteResult::NoEnvironment;
        }

        return $this->writeEnvironment([
            'project_id' => $projectId,
            'encryption_key' => $key,
            'env_values' => $values,
        ], $approve);
    }

    public function deploy(int $projectId, string $branch): array
    {
        $deployment = $this->client->write('envoyer-start-deployment-tool', [
            'project_id' => $projectId,
            'branch' => $branch,
        ], 'start deployment')['deployment'] ?? null;

        return is_array($deployment) ? $deployment : [];
    }

    public function listDeployments(int $projectId): array
    {
        return $this->section($projectId, 'deployments', 'list deployments');
    }

    public function getDeployment(int $projectId, int $deploymentId): array
    {
        return $this->sectionRecord($projectId, 'deployments', $deploymentId, 'deployment', 'get deployment');
    }

    /**
     * Looks once (0 seconds) instead of letting the MCP wait, so the caller keeps
     * its own rhythm and can show every status.
     */
    public function followDeployment(int $projectId, int $deploymentId): array
    {
        $answer = $this->client->read('envoyer-wait-for-deployment-tool', [
            'project_id' => $projectId,
            'deployment_id' => $deploymentId,
            'timeout_seconds' => 0,
        ], 'get deployment');

        return [
            ...(array) ($answer['deployment'] ?? []),
            'status' => $answer['status'] ?? null,
            'has_ended' => ($answer['has_ended'] ?? null) === true,
            'is_successful' => ($answer['is_successful'] ?? null) === true,
        ];
    }

    /**
     * The first call writes nothing and tells which keys differ. Only after the
     * approval the same change goes out with the confirmation that belongs to it.
     *
     * @param  Closure(EnvironmentChange): bool  $approve
     */
    private function writeEnvironment(#[SensitiveParameter] array $arguments, Closure $approve): EnvironmentWriteResult
    {
        $preview = $this->client->read('envoyer-update-environment-tool', $arguments, 'compare environment');
        $change = EnvironmentChange::fromPreview($preview);
        $confirmation = $preview['confirmation'] ?? null;

        if (! is_string($confirmation)) {
            return $change->isEmpty()
                ? EnvironmentWriteResult::Unchanged
                : throw EnvoyerApiException::withMessage('compare environment', 'the Nettt MCP gave no confirmation for this change. Nothing was written.');
        }

        if (! $approve($change)) {
            return EnvironmentWriteResult::Declined;
        }

        $answer = $this->client->write(
            'envoyer-update-environment-tool',
            [...$arguments, 'confirmation' => $confirmation],
            'update environment',
        );

        return match ($answer['is_written'] ?? null) {
            true => EnvironmentWriteResult::Written,
            false => throw EnvoyerApiException::withMessage('update environment', 'nothing was written, because the environment in Envoyer changed in the meantime. Run the command again to see the new difference.'),
            default => throw EnvoyerApiException::unknownOutcome('update environment', 'The Nettt MCP did not say whether it wrote the environment.'),
        };
    }

    private function findProject(array $filters): ?array
    {
        $projects = $this->records(
            $this->client->read('envoyer-list-projects-tool', $filters, 'find project'),
            'projects',
            'find project',
        );

        return $projects[0] ?? null;
    }

    /**
     * @return list<string>
     */
    private function hookNamesOfServer(int $projectId, int $serverId): array
    {
        $hooks = array_filter(
            $this->section($projectId, 'hooks', 'list deployment hooks'),
            static fn (array $hook): bool => in_array($serverId, array_column($hook['servers'] ?? [], 'id'), true),
        );

        return array_column($hooks, 'name');
    }

    private function section(int $projectId, string $section, string $action): array
    {
        return $this->records(
            $this->client->read('envoyer-get-project-tool', ['project_id' => $projectId, 'section' => $section], $action),
            $section,
            $action,
        );
    }

    private function sectionRecord(int $projectId, string $section, int $recordId, string $field, string $action): array
    {
        return $this->record(
            $this->client->read('envoyer-get-project-tool', [
                'project_id' => $projectId,
                'section' => $section,
                'record_id' => $recordId,
            ], $action),
            $field,
            $action,
        );
    }

    /**
     * A missing list is a failure, not an empty list: "this project does not
     * exist yet" would be a wrong conclusion that creates a second one.
     */
    private function records(array $answer, string $field, string $action): array
    {
        return is_array($answer[$field] ?? null)
            ? array_values($answer[$field])
            : throw EnvoyerApiException::withMessage($action, "the answer of the Nettt MCP has no `{$field}`.");
    }

    private function record(array $answer, string $field, string $action): array
    {
        return is_array($answer[$field] ?? null)
            ? $answer[$field]
            : throw EnvoyerApiException::withMessage($action, "the answer of the Nettt MCP has no `{$field}`.");
    }

    private function created(array $answer, string $field, string $action): array
    {
        return is_int($answer[$field]['id'] ?? null)
            ? $answer[$field]
            : throw EnvoyerApiException::unknownOutcome($action, "The answer of the Nettt MCP has no id for the new {$field}.");
    }
}
