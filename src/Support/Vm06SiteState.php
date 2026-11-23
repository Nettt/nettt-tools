<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;

final class Vm06SiteState
{
    public const STEP_SITE_CREATED = 'site_created';

    public const STEP_DATABASE_CREATED = 'database_created';

    public const STEP_ENVOYER_PROJECT_CREATED = 'envoyer_project_created';

    public const STEP_ENVOYER_SERVER_ADDED = 'envoyer_server_added';

    public const STEP_SSH_KEY_AUTHORIZED = 'ssh_key_authorized';

    public const STEP_SERVER_CONNECTION_VERIFIED = 'server_connection_verified';

    public const STEP_DEPLOYMENT_HOOKS_CREATED = 'deployment_hooks_created';

    public const STEP_ENVOYER_ENV_SET = 'envoyer_env_set';

    public const STEP_FIRST_DEPLOYMENT_STARTED = 'first_deployment_started';

    public const STEP_FIRST_DEPLOYMENT_FINISHED = 'first_deployment_finished';

    public const STEP_PUSH_TO_DEPLOY_ENABLED = 'push_to_deploy_enabled';

    public const STEP_DOMAIN_CHANGED_ON_SERVER = 'domain_changed_on_server';

    public const STEP_SERVER_APPLICATION_REFRESHED = 'server_application_refreshed';

    public const STEP_ENVOYER_PATH_UPDATED = 'envoyer_path_updated';

    public const STEP_ENVOYER_MONITOR_UPDATED = 'envoyer_monitor_updated';

    public const STEP_LOCAL_ENV_UPDATED = 'local_env_updated';

    public const STEP_ENVOYER_ENV_UPDATED = 'envoyer_env_updated';

    public const STEP_REMOTE_DEPLOY_TRIGGERED = 'remote_deploy_triggered';

    private function __construct(
        private readonly string $path,
        private string $domain,
        private string $slug,
        private string $startedAt,
        private array $completed,
        private array $data,
    ) {}

    public static function load(string $domain, string $slug, string $filename = '.nettt-vm06-state.json'): self
    {
        $path = base_path($filename);

        if (! File::exists($path)) {
            return self::fresh($path, $domain, $slug);
        }

        try {
            $payload = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            File::move($path, $path.'.broken-'.date('YmdHis'));

            return self::fresh($path, $domain, $slug);
        }

        if (! is_array($payload) || ! isset($payload['domain'])) {
            File::move($path, $path.'.broken-'.date('YmdHis'));

            return self::fresh($path, $domain, $slug);
        }

        if ($payload['domain'] !== $domain) {
            throw new RuntimeException(sprintf(
                'A different launch is in progress for "%s". Finish or remove %s before starting a new one.',
                $payload['domain'],
                $path,
            ));
        }

        return new self(
            path: $path,
            domain: $payload['domain'],
            slug: $payload['slug'] ?? $slug,
            startedAt: $payload['started_at'] ?? date(DATE_ATOM),
            completed: $payload['completed'] ?? [],
            data: $payload['data'] ?? [],
        );
    }

    private static function fresh(string $path, string $domain, string $slug): self
    {
        return new self(
            path: $path,
            domain: $domain,
            slug: $slug,
            startedAt: date(DATE_ATOM),
            completed: [],
            data: [],
        );
    }

    public function path(): string
    {
        return $this->path;
    }

    public function domain(): string
    {
        return $this->domain;
    }

    public function startedAt(): string
    {
        return $this->startedAt;
    }

    public function isFresh(): bool
    {
        return $this->completed === [];
    }

    public function completedSteps(): array
    {
        return array_keys(array_filter($this->completed));
    }

    public function isCompleted(string $step): bool
    {
        return ($this->completed[$step] ?? false) === true;
    }

    public function markCompleted(string $step, array $data = []): void
    {
        $this->completed[$step] = true;

        if ($data !== []) {
            $this->data = array_merge($this->data, $data);
        }

        $this->persist();
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
        $this->persist();
    }

    public function get(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    public function getDbCredentials(): ?array
    {
        $credentials = $this->data['db_credentials'] ?? null;

        return is_array($credentials) ? $credentials : null;
    }

    public function getEnvoyerProjectId(): ?int
    {
        $value = $this->data['envoyer_project_id'] ?? null;

        return is_int($value) ? $value : null;
    }

    public function getEnvoyerServerId(): ?int
    {
        $value = $this->data['envoyer_server_id'] ?? null;

        return is_int($value) ? $value : null;
    }

    public function delete(): void
    {
        if (File::exists($this->path)) {
            File::delete($this->path);
        }
    }

    private function persist(): void
    {
        $payload = [
            'domain' => $this->domain,
            'slug' => $this->slug,
            'started_at' => $this->startedAt,
            'completed' => $this->completed,
            'data' => $this->data,
        ];

        File::put($this->path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod($this->path, 0600);

        $this->ensureGitignored();
    }

    private function ensureGitignored(): void
    {
        $gitignore = base_path('.gitignore');
        $entry = basename($this->path);

        if (! File::exists($gitignore)) {
            return;
        }

        $contents = File::get($gitignore);

        if (preg_match('/^'.preg_quote($entry, '/').'$/m', $contents) === 1) {
            return;
        }

        File::append($gitignore, (str_ends_with($contents, "\n") ? '' : "\n").$entry."\n");
    }
}
