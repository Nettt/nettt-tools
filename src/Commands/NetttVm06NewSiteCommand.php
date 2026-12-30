<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use Nettt\NetttTools\Enums\EnvironmentWriteResult;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Nettt\NetttTools\Support\DevelopmentMail;
use Nettt\NetttTools\Support\EnvFile;
use Nettt\NetttTools\Support\EnvironmentApproval;
use Nettt\NetttTools\Support\McpKey;
use Nettt\NetttTools\Support\RemoteConnection;
use Nettt\NetttTools\Support\SharedPaths;
use Nettt\NetttTools\Support\Vm06Hostnames;
use Nettt\NetttTools\Support\Vm06NginxConfig;
use Nettt\NetttTools\Support\Vm06SiteState;
use RuntimeException;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;
use function Laravel\Prompts\warning;

final class NetttVm06NewSiteCommand extends Command
{
    protected $signature = 'nettt:vm06-new-site
        {domain : Domain to deploy to. An apex domain always becomes www (nettt.nl → www.nettt.nl); subdomains stay as-is (nettt.n3ttt.nl)}
        {slug : Project slug, lowercase letters/numbers/hyphens only (e.g. nettt)}
        {--alias=* : Extra hostname served by the same app, never www (e.g. --alias=store.craithlab.com)}
        {--provider= : Git provider of the repository: github or bitbucket (default: detected from the origin remote)}
        {--dry-run : Show all steps without executing them}
        {--force-reset : Discard any local resume state before starting}';

    protected $description = 'Create a new site on vm06 with Envoyer deployment';

    private const PHP_VERSION = 'php85';

    /**
     * A first deployment runs composer, npm and the cache warm-up on a fresh
     * release. Waiting longer is harmless: a re-run keeps waiting for the same
     * deployment.
     */
    private const FIRST_DEPLOYMENT_TIMEOUT_SECONDS = 1200;

    private const DEPLOYMENT_POLL_SECONDS = 10;

    private bool $dryRun = false;

    private Vm06SiteState $state;

    public function handle(EnvoyerService $envoyer, RemoteConnection $remote): int
    {
        $this->dryRun = (bool) $this->option('dry-run');

        if ($this->dryRun) {
            warning('DRY-RUN MODE — no changes will be made');
            $this->newLine();
        }

        $slug = (string) $this->argument('slug');

        try {
            $hostnames = Vm06Hostnames::fromInput((string) $this->argument('domain'), $this->aliasOptions());
        } catch (InvalidArgumentException $e) {
            error($e->getMessage());

            return self::FAILURE;
        }

        $domain = $hostnames->canonical;

        if (! preg_match('/^[a-z0-9-]+$/', $slug)) {
            error('Invalid slug: only lowercase letters, numbers and hyphens are allowed.');

            return self::FAILURE;
        }

        $providerOption = $this->option('provider');
        $forcedProvider = null;

        if ($providerOption !== null && $providerOption !== '') {
            $forcedProvider = GitProvider::tryFrom(strtolower((string) $providerOption));

            if ($forcedProvider === null) {
                error("Invalid --provider \"{$providerOption}\": use github or bitbucket.");

                return self::FAILURE;
            }
        }

        try {
            if (! $envoyer->isConfigured()) {
                error(EnvoyerService::NO_ACCESS);

                return self::FAILURE;
            }
        } catch (EnvoyerApiException $e) {
            error($e->getMessage());

            return self::FAILURE;
        }

        if ($envoyer->usesLegacyToken()) {
            warning(EnvoyerService::LEGACY_NOTICE);
        }

        if ($this->option('force-reset') && ! $this->dryRun) {
            $existing = base_path('.nettt-vm06-state.json');
            if (File::exists($existing)) {
                File::delete($existing);
                warning('Local resume state cleared (--force-reset).');
            }
        }

        try {
            $this->state = Vm06SiteState::load($domain, $slug);
        } catch (RuntimeException $e) {
            error($e->getMessage());

            return self::FAILURE;
        }

        if (! $this->state->isFresh()) {
            $this->newLine();
            warning(sprintf(
                'Resume detected from %s — %d steps already completed.',
                $this->state->startedAt(),
                count($this->state->completedSteps()),
            ));
            foreach ($this->state->completedSteps() as $step) {
                $this->line('  ✓ '.$step);
            }
            $this->newLine();
        }

        $gitRemote = $this->detectGitRemote();
        $provider = $forcedProvider ?? GitProvider::fromRemote($gitRemote) ?? GitProvider::from(select(
            label: 'Git provider',
            options: collect(GitProvider::cases())
                ->mapWithKeys(fn (GitProvider $case) => [$case->value => $case->label()])
                ->all(),
            default: GitProvider::GitHub->value,
        ));

        $repository = EnvoyerService::normalizeRepository(text(
            label: "{$provider->label()} repository",
            default: self::defaultRepository($gitRemote, $provider, $slug),
            required: true,
        ));

        $branch = select(
            label: 'Git branch',
            options: ['main', 'master'],
            default: 'main',
        );

        $projectType = select(
            label: 'Project type',
            options: ['laravel' => 'Laravel', 'statamic' => 'Statamic'],
            default: 'statamic',
        );

        $isLaravel = $projectType === 'laravel';
        $createDatabase = confirm(label: 'Create database?', default: $isLaravel);

        $dbName = $createDatabase ? "{$slug}_cms" : null;
        $deploymentPath = "/srv/www/sites/{$domain}";

        $this->newLine();
        info('=== Overview ===');
        $this->table(
            ['Setting', 'Value'],
            [
                ['Project slug', $slug],
                ['Project type', $projectType],
                ['Domain (canonical)', $domain],
                ['Redirects to canonical', $hostnames->redirectHosts === [] ? '-' : implode(', ', $hostnames->redirectHosts)],
                ['Aliases (same app)', $hostnames->aliases === [] ? '-' : implode(', ', $hostnames->aliases)],
                ['APP_URL', $hostnames->appUrl()],
                ['Repository', "{$repository} ({$provider->label()})"],
                ['Branch', $branch],
                ['PHP version', self::PHP_VERSION],
                ['Database', $createDatabase ? "Yes ({$dbName})" : 'No'],
                ['Deployment path', $deploymentPath],
            ],
        );

        $this->newLine();
        info('=== Pre-flight checks ===');

        if (! $this->preFlightChecks($remote, $envoyer, $domain, $repository, $provider)) {
            return self::FAILURE;
        }

        if ($this->dryRun) {
            $this->printDryRunSummary($hostnames, $slug, $dbName, $repository, $provider, $deploymentPath, $createDatabase);

            return self::SUCCESS;
        }

        $this->newLine();
        info('=== Server Setup ===');

        if (! $this->setupServer($remote, $hostnames, $slug, $createDatabase, $dbName)) {
            return $this->failureExit('server setup');
        }

        $this->newLine();
        info('=== Envoyer Setup ===');

        $envoyerData = $this->setupEnvoyer($envoyer, $remote, $slug, $repository, $provider, $branch, $deploymentPath, $domain);

        if ($envoyerData === null) {
            return $this->failureExit('Envoyer setup');
        }

        $projectData = $envoyerData['project'];
        $serverData = $envoyerData['server'];

        $this->newLine();
        info('=== Environment ===');

        if (! $this->setupEnvironment($envoyer, $projectData, $serverData, $domain)) {
            return $this->failureExit('environment configuration');
        }

        $this->newLine();
        info('=== Local .env ===');
        $this->updateLocalEnvFile('REMOTE_SITE_FOLDER', $domain);

        $this->newLine();
        info('=== Push-to-deploy ===');
        $this->enableAutoDeploy($envoyer, $projectData);

        $this->newLine();
        info('=== First Deployment ===');

        if (! $this->runFirstDeployment($envoyer, $projectData, $branch)) {
            return $this->failureExit('first deployment');
        }

        $this->newLine();
        info('=== Content Push ===');

        $type = ProjectType::from($projectType);

        if (confirm($this->contentPushQuestion($type)) && ! $this->pushContent($type, $domain)) {
            return $this->failureExit('content push');
        }

        $this->newLine();
        info('=== Summary ===');
        $this->showSummary($domain, $projectData);

        $this->state->delete();
        info('Resume state cleared. Setup complete.');

        return self::SUCCESS;
    }

    private function failureExit(string $stepName): int
    {
        $this->newLine();
        error("Failed during {$stepName}.");
        $this->line('State preserved at: '.$this->state->path());
        $this->line('Re-run the same command to resume from where it stopped.');

        return self::FAILURE;
    }

    private function detectGitRemote(): ?string
    {
        $result = Process::path(base_path())->run(['git', 'config', '--get', 'remote.origin.url']);

        if (! $result->successful()) {
            return null;
        }

        $url = trim($result->output());

        return $url === '' ? null : $url;
    }

    /**
     * The origin remote is the default repository, unless the provider was
     * overridden to another provider than the remote points at: then the remote
     * is a different repository and the Nettt account on the chosen provider
     * is the better guess.
     */
    public static function defaultRepository(?string $remote, GitProvider $provider, string $slug): string
    {
        $detected = GitProvider::fromRemote($remote);

        if ($remote !== null && $remote !== '' && ($detected === null || $detected === $provider)) {
            return EnvoyerService::normalizeRepository($remote);
        }

        return "{$provider->defaultOwner()}/{$slug}";
    }

    /**
     * @return list<string>
     */
    private function aliasOptions(): array
    {
        $aliases = [];
        foreach ((array) $this->option('alias') as $value) {
            foreach (explode(',', (string) $value) as $alias) {
                if (trim($alias) !== '') {
                    $aliases[] = trim($alias);
                }
            }
        }

        return $aliases;
    }

    private function printDryRunSummary(Vm06Hostnames $hostnames, string $slug, ?string $dbName, string $repository, GitProvider $provider, string $deploymentPath, bool $createDatabase): void
    {
        $domain = $hostnames->canonical;

        $this->newLine();
        info('=== Generated nginx config ===');
        $this->line(Vm06NginxConfig::forNewSite($hostnames, $slug));

        $this->newLine();
        info('=== Dry-run summary ===');
        info('The following steps would be executed:');
        info('1. Server: upload nginx config to '.Vm06NginxConfig::remoteUploadPath($domain));
        info('   Server: '.$this->addSiteCommand($hostnames, $slug));
        if ($createDatabase) {
            info("2. Server: sudo sh /home/nettt/create-db.sh {$dbName}");
        }
        info("3. Envoyer: Create project with {$provider->label()} repo {$repository} (monitor: https://{$domain})");
        info("4. Envoyer: Add server VM06 with path {$deploymentPath}");
        info('5. Server: Add Envoyer SSH key to authorized_keys');
        info('6. Envoyer: Wait for server connection to be verified');
        info('7. Envoyer: Create deployment hooks (deploy + optimize)');
        info('8. Envoyer: Set environment variables from local .env');
        info('9. Local: Set REMOTE_SITE_FOLDER in .env and .env.example');
        info('10. Envoyer: Enable push-to-deploy (source flag + webhook)');
        info('11. Envoyer: Start first deployment and wait until it has finished');
        info('12. Server: Push local content (optional), only after the first deployment finished');
        $this->newLine();
        info('Dry-run completed. No changes were made.');
    }

    private function preFlightChecks(RemoteConnection $remote, EnvoyerService $envoyer, string $domain, string $repository, GitProvider $provider): bool
    {
        info('Testing SSH connection to vm06...');
        $probe = $remote->probeConnection();
        if (! $probe->successful()) {
            error('Cannot establish SSH connection to vm06.');
            $stderr = trim($probe->errorOutput());
            if ($stderr !== '') {
                $this->line('  '.$stderr);
            }
            $this->line('  Hint: load your SSH key with `ssh-add ~/.ssh/id_ed25519` (or equivalent).');

            return false;
        }
        $this->line('  ✓ SSH connection works');

        $directoryExists = $remote->remoteDirectoryExists("/srv/www/sites/{$domain}");

        if ($directoryExists) {
            if ($this->state->isCompleted(Vm06SiteState::STEP_SITE_CREATED)) {
                $this->line("  ✓ {$domain} already created (resume)");
            } else {
                warning("Directory /srv/www/sites/{$domain} exists but no local resume state.");
                if (! confirm('Treat as already completed and continue?', default: false)) {
                    error('Aborted. Choose a different domain or remove the directory on vm06.');

                    return false;
                }
                $this->state->markCompleted(Vm06SiteState::STEP_SITE_CREATED);
                $this->line("  ✓ {$domain} accepted as completed");
            }
        } else {
            $this->line("  ✓ {$domain} does not exist on server yet");
        }

        info('Checking if project already exists in Envoyer...');

        try {
            $existing = $envoyer->findProjectByRepository($repository, $provider);
        } catch (EnvoyerApiException $e) {
            error('Cannot reach Envoyer: '.$e->getMessage());

            return false;
        }

        if ($existing !== null) {
            $stateProjectId = $this->state->getEnvoyerProjectId();
            if ($stateProjectId === $existing['id']) {
                $this->line("  ✓ Envoyer project \"{$existing['name']}\" reused (resume)");
            } else {
                warning("Repository {$repository} already exists in Envoyer as project \"{$existing['name']}\" (ID: {$existing['id']}).");
                $choice = select(
                    label: 'How do you want to proceed?',
                    options: [
                        'new' => 'Create a new Envoyer project with the same repository',
                        'reuse' => "Reuse existing project \"{$existing['name']}\"",
                        'abort' => 'Abort',
                    ],
                    default: 'new',
                );

                if ($choice === 'abort') {
                    error('Aborted.');

                    return false;
                }

                if ($choice === 'reuse') {
                    $this->state->set('envoyer_project_id', (int) $existing['id']);
                    $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_PROJECT_CREATED);
                    $this->line('  ✓ Envoyer project accepted as completed');
                } else {
                    $this->line('  ✓ Will create a new Envoyer project with the same repository');
                }
            }
        } else {
            $this->line('  ✓ Project does not exist in Envoyer yet');
        }

        $this->newLine();
        $this->line('✓ All pre-flight checks passed');

        return true;
    }

    private function addSiteCommand(Vm06Hostnames $hostnames, string $slug): string
    {
        return implode(' ', array_map('escapeshellarg', [
            ...['sudo', 'sh', '/home/nettt/addsite.sh'],
            $hostnames->canonical,
            $slug,
            Vm06NginxConfig::remoteUploadPath($hostnames->canonical),
            ...$hostnames->certificateNames(),
        ]));
    }

    private function setupServer(RemoteConnection $remote, Vm06Hostnames $hostnames, string $slug, bool $createDatabase, ?string $dbName): bool
    {
        $domain = $hostnames->canonical;

        if ($this->state->isCompleted(Vm06SiteState::STEP_SITE_CREATED)) {
            $this->line('✓ Site already created (resume)');
        } else {
            info("Uploading nginx config for {$domain}...");
            $upload = $remote->uploadContents(
                Vm06NginxConfig::forNewSite($hostnames, $slug),
                Vm06NginxConfig::remoteUploadPath($domain),
            );

            if (! $upload->successful()) {
                error('Failed to upload the nginx config: '.trim($upload->errorOutput()));

                return false;
            }

            info("Creating site on vm06: {$domain}...");
            $result = $remote->executeLongRunningRemoteCommand($this->addSiteCommand($hostnames, $slug));
            $this->line($result->output());

            if (! $result->successful()) {
                error("Failed to create site (exit code {$result->exitCode()}):");
                if ($result->errorOutput()) {
                    $this->line($result->errorOutput());
                }

                return false;
            }

            $this->state->markCompleted(Vm06SiteState::STEP_SITE_CREATED);
            $this->line("✓ Site {$domain} created");
        }

        if (! $createDatabase || $dbName === null) {
            return true;
        }

        if ($this->state->isCompleted(Vm06SiteState::STEP_DATABASE_CREATED)) {
            $this->line('✓ Database already created (resume)');

            return true;
        }

        $this->newLine();
        info("Creating database: {$dbName}...");
        $result = $remote->executeRemoteCommand("sudo sh /home/nettt/create-db.sh {$dbName}");

        if (! $result->successful()) {
            warning('Failed to create database. This can be done manually later.');
            if ($result->errorOutput()) {
                $this->line($result->errorOutput());
            }

            return true;
        }

        $credentials = $this->parseDatabaseCredentials($result->output());

        if ($credentials === null) {
            warning('Database script ran but credentials could not be parsed from output.');

            return true;
        }

        $this->state->markCompleted(
            Vm06SiteState::STEP_DATABASE_CREATED,
            ['db_credentials' => $credentials],
        );
        $this->line("✓ Database {$dbName} created (credentials stored locally in resume state)");

        return true;
    }

    /**
     * @return array{project: array, server: array}|null
     */
    private function setupEnvoyer(
        EnvoyerService $envoyer,
        RemoteConnection $remote,
        string $slug,
        string $repository,
        GitProvider $provider,
        string $branch,
        string $deploymentPath,
        string $domain,
    ): ?array {
        try {
            $projectData = $this->ensureEnvoyerProject($envoyer, $slug, $repository, $provider, $branch, $domain);
            $serverData = $this->ensureEnvoyerServer($envoyer, $projectData, $deploymentPath);

            $this->ensureSshKeyAuthorized($envoyer, $remote, $projectData, $serverData);

            if (! $this->ensureServerConnectionVerified($envoyer, $projectData, $serverData)) {
                return null;
            }

            $this->ensureDeploymentHooks($envoyer, $projectData, $serverData);

            return ['project' => $projectData, 'server' => $serverData];
        } catch (EnvoyerApiException $e) {
            error('Envoyer API error: '.$e->getMessage());
            $this->line("  Hint: Envoyer must be connected to {$provider->label()} (Envoyer > Account > Source Control) with access to {$repository}.");

            return null;
        }
    }

    private function ensureEnvoyerProject(EnvoyerService $envoyer, string $slug, string $repository, GitProvider $provider, string $branch, string $domain): array
    {
        $existingId = $this->state->getEnvoyerProjectId();

        if ($this->state->isCompleted(Vm06SiteState::STEP_ENVOYER_PROJECT_CREATED) && $existingId !== null) {
            $this->line("✓ Envoyer project reused from state (ID: {$existingId})");

            return $envoyer->getProject($existingId);
        }

        $monitorUrl = "https://{$domain}";

        info("Creating project in Envoyer: {$slug}...");
        $projectData = $envoyer->createProject($slug, $repository, $branch, $monitorUrl, $provider);
        $this->state->set('envoyer_project_id', (int) $projectData['id']);
        $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_PROJECT_CREATED);
        $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_MONITOR_UPDATED);
        $this->line("✓ Project created in Envoyer (ID: {$projectData['id']}, monitor: {$monitorUrl})");

        return $projectData;
    }

    private function ensureEnvoyerServer(EnvoyerService $envoyer, array $projectData, string $deploymentPath): array
    {
        $existingServerId = $this->state->getEnvoyerServerId();

        if ($this->state->isCompleted(Vm06SiteState::STEP_ENVOYER_SERVER_ADDED) && $existingServerId !== null) {
            $this->line("✓ Envoyer server reused from state (ID: {$existingServerId})");

            return $envoyer->getServer((int) $projectData['id'], $existingServerId);
        }

        $existing = $envoyer->findServerByDeploymentPath((int) $projectData['id'], $deploymentPath);
        if ($existing !== null) {
            $this->state->set('envoyer_server_id', (int) $existing['id']);
            $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_SERVER_ADDED);
            $this->line("✓ Existing server reused (ID: {$existing['id']})");

            return $existing;
        }

        info('Adding server VM06 to project...');
        $serverData = $envoyer->addServer((int) $projectData['id'], $deploymentPath, self::PHP_VERSION);
        $this->state->set('envoyer_server_id', (int) $serverData['id']);
        $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_SERVER_ADDED);
        $this->line("✓ Server VM06 added (ID: {$serverData['id']})");

        return $serverData;
    }

    private function ensureSshKeyAuthorized(EnvoyerService $envoyer, RemoteConnection $remote, array $projectData, array $serverData): void
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_SSH_KEY_AUTHORIZED)) {
            $this->line('✓ SSH key already authorized on vm06 (resume)');

            return;
        }

        info('Retrieving SSH key from Envoyer...');
        $publicKey = $envoyer->getServerPublicKey((int) $projectData['id'], (int) $serverData['id']);

        info('Adding SSH key to vm06 authorized_keys...');
        $escapedKey = str_replace('"', '\\"', $publicKey);
        $result = $remote->executeRemoteCommand("echo \"{$escapedKey}\" >> /home/nettt/.ssh/authorized_keys");

        if (! $result->successful()) {
            throw new RuntimeException('Failed to add SSH key to vm06: '.$result->errorOutput());
        }

        $this->state->markCompleted(Vm06SiteState::STEP_SSH_KEY_AUTHORIZED);
        $this->line('✓ SSH key added to vm06');
    }

    private function ensureServerConnectionVerified(EnvoyerService $envoyer, array $projectData, array $serverData): bool
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_SERVER_CONNECTION_VERIFIED)) {
            $this->line('✓ Server connection already verified (resume)');

            return true;
        }

        info('Verifying server connection in Envoyer...');
        $envoyer->refreshServerConnection((int) $projectData['id'], (int) $serverData['id']);

        $maxAttempts = 10;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            Sleep::for(3)->seconds();
            $check = $envoyer->getServer((int) $projectData['id'], (int) $serverData['id']);
            $status = $check['connection_status'] ?? 'unknown';

            if ($status === 'successful') {
                $this->state->markCompleted(Vm06SiteState::STEP_SERVER_CONNECTION_VERIFIED);
                $this->line('✓ Server connection verified');

                return true;
            }

            if ($status === 'failed') {
                error('Envoyer reports server connection failed.');
                $this->line('  Verify SSH key is in /home/nettt/.ssh/authorized_keys on vm06 and re-run to resume.');

                return false;
            }

            $this->line(sprintf('  Status "%s" — retrying (%d/%d)...', $status, $attempt, $maxAttempts));
        }

        error('Server connection did not become "successful" within timeout.');
        $this->line('  Re-run the command to resume — Envoyer may need more time to verify.');

        return false;
    }

    private function ensureDeploymentHooks(EnvoyerService $envoyer, array $projectData, array $serverData): void
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_DEPLOYMENT_HOOKS_CREATED)) {
            $this->line('✓ Deployment hooks already created (resume)');

            return;
        }

        info('Creating deployment hooks...');
        $envoyer->createDeploymentHooks((int) $projectData['id'], (int) $serverData['id']);
        $this->state->markCompleted(Vm06SiteState::STEP_DEPLOYMENT_HOOKS_CREATED);
        $this->line('✓ 2 deployment hooks created (deploy + optimize)');
    }

    private function setupEnvironment(
        EnvoyerService $envoyer,
        array $projectData,
        array $serverData,
        string $domain,
    ): bool {
        if ($this->state->isCompleted(Vm06SiteState::STEP_ENVOYER_ENV_SET)) {
            $this->line('✓ Environment variables already set in Envoyer (resume)');

            return true;
        }

        $encryptionKey = text(
            label: 'Envoyer environment encryption key',
            default: 'test',
            required: true,
        );

        try {
            $envContent = $this->buildProductionEnv($domain, $this->state->getDbCredentials());
        } catch (InvalidFileException) {
            error(__('De lokale .env kan niet worden gelezen. Controleer de opmaak en probeer opnieuw.'));

            return false;
        }

        $this->newLine();
        info('Environment variables for Envoyer:');
        $this->line($this->maskSensitiveLines($envContent));

        try {
            $result = $envoyer->updateEnvironment(
                (int) $projectData['id'],
                $encryptionKey,
                $envContent,
                [(int) $serverData['id']],
                (new EnvironmentApproval($this, EnvironmentApproval::canAsk($this->input->isInteractive())))(...),
            );

            if ($result === EnvironmentWriteResult::Declined) {
                warning('The environment was not written to Envoyer.');

                return false;
            }

            $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_ENV_SET);
            $this->line('✓ Environment variables set in Envoyer');

            return true;
        } catch (EnvoyerApiException $e) {
            error('Failed to set environment: '.$e->getMessage());

            return false;
        }
    }

    private function maskSensitiveLines(string $env): string
    {
        $masked = [];
        foreach (explode("\n", $env) as $line) {
            if (preg_match('/^((?:export\s+)?(?:DB_PASSWORD|APP_KEY|MAIL_PASSWORD|MAIL_URL|.*_SECRET|.*_TOKEN))\s*=.+$/i', $line, $m)) {
                $masked[] = $m[1].'=********';

                continue;
            }
            $masked[] = $line;
        }

        return implode("\n", $masked);
    }

    private function buildProductionEnv(string $domain, ?array $dbCredentials): string
    {
        $localEnvPath = base_path('.env');

        if (! File::exists($localEnvPath)) {
            return $this->buildMinimalProductionEnv($domain, $dbCredentials);
        }

        $skipPrefixes = [
            'DEBUGBAR_', 'TELESCOPE_', 'IGNITION_', 'VITE_', 'MIX_',
            'ENVOYER_API_TOKEN', McpKey::ENVIRONMENT_VARIABLE, 'HERD_', 'REVERB_',
        ];

        $skipKeys = [
            'LOG_CHANNEL', 'LOG_STACK', 'LOG_LEVEL',
            'BROADCAST_CONNECTION', 'FILESYSTEM_DISK', 'QUEUE_CONNECTION',
            'SESSION_DRIVER', 'SESSION_LIFETIME',
            'MEMCACHED_HOST', 'REDIS_HOST', 'REDIS_PASSWORD', 'REDIS_PORT',
            'CACHE_STORE', 'CACHE_PREFIX',
        ];

        $overrides = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => "https://{$domain}",
            'REMOTE_SITE_FOLDER' => $domain,
        ];

        if ($dbCredentials !== null) {
            $overrides['DB_HOST'] = 'localhost';
            $overrides['DB_PORT'] = '3306';
            $overrides['DB_DATABASE'] = $dbCredentials['database'];
            $overrides['DB_USERNAME'] = $dbCredentials['username'];
            $overrides['DB_PASSWORD'] = $dbCredentials['password'];
        }

        $localEnv = File::get($localEnvPath);
        $localSettings = Dotenv::parse($localEnv);
        $mailer = $localSettings['MAIL_MAILER'] ?? $localSettings['MAIL_DRIVER'] ?? '';
        $usesDevelopmentMail = DevelopmentMail::usesDevelopmentSmtp([
            'transport' => $mailer,
            'host' => $localSettings['MAIL_HOST'] ?? '127.0.0.1',
            'port' => $localSettings['MAIL_PORT'] ?? null,
            'url' => $mailer === 'smtp' ? ($localSettings['MAIL_URL'] ?? null) : null,
        ]);

        if ($usesDevelopmentMail) {
            warning(__('De lokale SMTP-instelling is bedoeld voor ontwikkeling. De nieuwe site gebruikt sendmail op vm06.'));
        }

        if ($usesDevelopmentMail || in_array($mailer, ['', 'null', 'log', 'array'], true)) {
            $overrides['MAIL_MAILER'] = 'sendmail';

            if (isset($localSettings['MAIL_DRIVER'])) {
                $overrides['MAIL_DRIVER'] = 'sendmail';
            }

            $skipKeys = [
                ...$skipKeys,
                'MAIL_MAILER', 'MAIL_DRIVER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_URL',
                'MAIL_SCHEME', 'MAIL_ENCRYPTION', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_SENDMAIL_PATH',
            ];
        }

        $result = [];

        foreach (explode("\n", $localEnv) as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $equalsPos = strpos($trimmed, '=');
            if ($equalsPos === false) {
                continue;
            }

            $key = preg_replace('/^export\s+/', '', trim(substr($trimmed, 0, $equalsPos)));
            $value = substr($trimmed, $equalsPos + 1);

            if ($value === '' || $value === '""' || $value === "''") {
                continue;
            }

            if ($this->keyHasPrefix($key, $skipPrefixes) || in_array($key, $skipKeys, true)) {
                continue;
            }

            if (isset($overrides[$key])) {
                $result[] = "{$key}={$overrides[$key]}";
                unset($overrides[$key]);
            } else {
                $result[] = $trimmed;
            }
        }

        foreach ($overrides as $key => $value) {
            $result[] = "{$key}={$value}";
        }

        return implode("\n", $result);
    }

    private function keyHasPrefix(string $key, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function buildMinimalProductionEnv(string $domain, ?array $dbCredentials): string
    {
        $lines = [
            'APP_ENV=production',
            'APP_DEBUG=false',
            "APP_URL=https://{$domain}",
            "REMOTE_SITE_FOLDER={$domain}",
            'MAIL_MAILER=sendmail',
        ];

        if ($dbCredentials !== null) {
            $lines = array_merge($lines, [
                'DB_CONNECTION=mysql',
                'DB_HOST=localhost',
                'DB_PORT=3306',
                "DB_DATABASE={$dbCredentials['database']}",
                "DB_USERNAME={$dbCredentials['username']}",
                "DB_PASSWORD={$dbCredentials['password']}",
            ]);
        }

        return implode("\n", $lines);
    }

    /**
     * The content push must wait for the first deployment: the deploy hook
     * creates shared/ and replaces <site>/public with a symlink to
     * current/public, which removes anything pushed into <site>/public before.
     */
    private function runFirstDeployment(EnvoyerService $envoyer, array $projectData, string $branch): bool
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_FIRST_DEPLOYMENT_FINISHED)) {
            $this->line('✓ First deployment already finished (resume)');

            return true;
        }

        $projectId = (int) $projectData['id'];

        try {
            $deployment = $this->resumedFirstDeployment($envoyer, $projectId);

            if ($deployment !== null && EnvoyerService::deploymentFailed($deployment)) {
                warning(sprintf(
                    'Deployment %d ended with status "%s"; starting a new deployment.',
                    $deployment['id'],
                    $deployment['status'],
                ));
                $deployment = null;
            }

            $deployment ??= $this->startFirstDeployment($envoyer, $projectId, $branch);

            if ($deployment === null) {
                error('Envoyer accepted the deployment, but it did not appear in the deployment list.');
                $this->line("  Check https://envoyer.io/projects/{$projectId}. A re-run waits for the deployment before pushing content.");

                return false;
            }

            $deployment = $this->waitForDeployment($envoyer, $projectId, (int) $deployment['id']);
        } catch (EnvoyerApiException $e) {
            error('Envoyer API error during the first deployment: '.$e->getMessage());
            $this->line('  A re-run waits for the deployment before pushing content.');

            return false;
        }

        $status = (string) ($deployment['status'] ?? 'unknown');

        if (EnvoyerService::deploymentFinished($deployment)) {
            $this->state->markCompleted(Vm06SiteState::STEP_FIRST_DEPLOYMENT_FINISHED);
            $this->line("✓ First deployment {$deployment['id']} finished");

            return true;
        }

        if (EnvoyerService::deploymentFailed($deployment)) {
            error("First deployment {$deployment['id']} ended with status \"{$status}\". The content push is skipped.");
            $this->line("  Check the deployment log at https://envoyer.io/projects/{$projectId} and fix the cause.");
            $this->line('  A re-run starts a new deployment and pushes the content once it has finished.');

            return false;
        }

        error(sprintf(
            'First deployment %d did not finish within %d minutes (last status "%s"). The content push is skipped.',
            $deployment['id'],
            intdiv(self::FIRST_DEPLOYMENT_TIMEOUT_SECONDS, 60),
            $status,
        ));
        $this->line('  A re-run keeps waiting for this deployment and pushes the content once it has finished.');

        return false;
    }

    /**
     * A deployment started by an earlier run (or by 1.79.0, which did not
     * store the deployment id) is picked up again instead of starting another.
     * That includes a start that got no clear answer: anything newer than the
     * deployment from before that start is the one it started.
     */
    private function resumedFirstDeployment(EnvoyerService $envoyer, int $projectId): ?array
    {
        $previousId = $this->state->get('deployment_id_before_first');

        if (! $this->state->isCompleted(Vm06SiteState::STEP_FIRST_DEPLOYMENT_STARTED) && $previousId === null) {
            return null;
        }

        $deploymentId = $this->state->get('first_deployment_id');

        $deployment = is_int($deploymentId)
            ? $envoyer->getDeployment($projectId, $deploymentId) + ['id' => $deploymentId]
            : $envoyer->latestDeployment($projectId);

        if ($deployment === null || (int) $deployment['id'] <= (int) $previousId) {
            return null;
        }

        $this->state->set('first_deployment_id', (int) $deployment['id']);
        $this->line("✓ First deployment already started (ID: {$deployment['id']}, resume)");

        return $deployment;
    }

    private function startFirstDeployment(EnvoyerService $envoyer, int $projectId, string $branch): ?array
    {
        info("Starting deployment of branch {$branch}...");

        $previousId = $envoyer->latestDeployment($projectId)['id'] ?? null;
        $this->state->set('deployment_id_before_first', (int) $previousId);
        $this->state->set('first_deployment_id', null);
        $response = $envoyer->deploy($projectId, $branch);
        $this->state->markCompleted(Vm06SiteState::STEP_FIRST_DEPLOYMENT_STARTED);

        $deployment = isset($response['id'])
            ? $response
            : $envoyer->findDeploymentStartedAfter($projectId, $previousId === null ? null : (int) $previousId);

        if ($deployment === null) {
            return null;
        }

        $this->state->set('first_deployment_id', (int) $deployment['id']);
        $this->line("  Deployment ID: {$deployment['id']}");
        $this->line("  Follow it at: https://envoyer.io/projects/{$projectId}");

        return $deployment;
    }

    private function waitForDeployment(EnvoyerService $envoyer, int $projectId, int $deploymentId): array
    {
        info(sprintf(
            'Waiting for deployment %d to finish (checking every %ds, up to %d minutes)...',
            $deploymentId,
            self::DEPLOYMENT_POLL_SECONDS,
            intdiv(self::FIRST_DEPLOYMENT_TIMEOUT_SECONDS, 60),
        ));

        $lastStatus = null;

        return $envoyer->waitForDeployment(
            $projectId,
            $deploymentId,
            self::FIRST_DEPLOYMENT_TIMEOUT_SECONDS,
            self::DEPLOYMENT_POLL_SECONDS,
            function (array $deployment, int $elapsed) use (&$lastStatus): void {
                $status = (string) ($deployment['status'] ?? 'unknown');

                if ($status !== $lastStatus || $elapsed % 60 === 0) {
                    $this->line(sprintf('  %dm%02ds  %s', intdiv($elapsed, 60), $elapsed % 60, $status));
                    $lastStatus = $status;
                }
            },
        );
    }

    private function contentPushQuestion(ProjectType $type): string
    {
        return $type->isLaravel()
            ? 'Push the local database and files ('.implode(', ', SharedPaths::laravel()).') to production?'
            : 'Push the local assets ('.implode(', ', SharedPaths::statamicAssets()).') to production?';
    }

    /**
     * Resolved after the first deployment: the remote connection and the sync
     * strategy are rebuilt for the new site folder (REMOTE_SITE_FOLDER was only
     * just written to .env), so the strategy checks the shared/ layout as it is
     * now instead of reusing a result from before the deployment.
     */
    private function pushContent(ProjectType $type, string $domain): bool
    {
        config()->set('nettt-tools.remote.site_folder', $domain);
        app()->forgetInstance(RemoteConnection::class);
        app()->forgetInstance(SyncStrategy::class);

        $remote = app(RemoteConnection::class);
        $strategy = app(SyncStrategy::class);

        $requiredDirectories = $type->isStatamic() ? ['current', 'shared'] : ['current'];

        foreach ($requiredDirectories as $directory) {
            $path = $remote->getRemotePath($directory);

            if (! $remote->remoteDirectoryExists($path)) {
                error("{$path} does not exist on vm06 although the first deployment finished. The content push is skipped: the next deployment would remove files pushed now.");
                $this->line('  Check the output of the "Bash deploy" hook in Envoyer, deploy again and re-run this command.');

                return false;
            }
        }

        if ($type->isLaravel()) {
            info('Pushing database to production...');

            if ($strategy->pushDatabase() !== 0) {
                error('Failed to push the database.');

                return false;
            }

            $this->line('✓ Database pushed to production');
        }

        info('Pushing files to production...');

        if ($strategy->pushAssets($type) !== 0) {
            error('Failed to push the files.');

            return false;
        }

        $this->line('✓ Files pushed to production');

        return true;
    }

    private function enableAutoDeploy(EnvoyerService $envoyer, array $projectData): void
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_PUSH_TO_DEPLOY_ENABLED)) {
            $this->line('✓ Push-to-deploy already enabled (resume)');

            return;
        }

        try {
            $envoyer->enablePushToDeploy((int) $projectData['id']);
            $this->state->markCompleted(Vm06SiteState::STEP_PUSH_TO_DEPLOY_ENABLED);
            $this->line('✓ Push-to-deploy enabled');
        } catch (EnvoyerApiException $e) {
            warning('Failed to enable push-to-deploy: '.$e->getMessage());
            warning('Enable this manually in Envoyer under Project Settings > Source Control. The account connected to the git provider needs admin rights on the repository to register the webhook.');
        }
    }

    private function showSummary(string $domain, array $projectData): void
    {
        $rows = [
            ['Site URL', "https://{$domain}"],
            ['Envoyer project', "https://envoyer.io/projects/{$projectData['id']}"],
        ];

        $credentials = $this->state->getDbCredentials();
        if ($credentials !== null) {
            $rows[] = ['Database', $credentials['database']];
            $rows[] = ['DB user', $credentials['username']];
            $rows[] = ['DB password', $credentials['password']];
        }

        $this->table(['', ''], $rows);

        $this->newLine();
        info('Completed steps:');
        foreach ($this->state->completedSteps() as $i => $step) {
            $this->line(sprintf('  %d. %s', $i + 1, $step));
        }
    }

    private function updateLocalEnvFile(string $key, string $value): void
    {
        foreach (['.env', '.env.example'] as $file) {
            $path = base_path($file);

            if (! File::exists($path)) {
                continue;
            }

            File::put($path, EnvFile::set(File::get($path), $key, $value));
            $this->line("✓ {$key}={$value} set in {$file}");
        }
    }

    private function parseDatabaseCredentials(string $output): ?array
    {
        $keys = [
            'database' => 'DB_DATABASE',
            'username' => 'DB_USERNAME',
            'password' => 'DB_PASSWORD',
        ];

        $credentials = [];

        foreach (explode("\n", $output) as $line) {
            foreach ($keys as $field => $envKey) {
                $prefix = "{$envKey}=";
                if (str_starts_with($line, $prefix)) {
                    $credentials[$field] = trim(substr($line, strlen($prefix)));
                }
            }
        }

        if (count($credentials) !== count($keys)) {
            return null;
        }

        return $credentials;
    }
}
