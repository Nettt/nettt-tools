<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Nettt\NetttTools\Support\RemoteConnection;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;
use function Laravel\Prompts\warning;

final class NetttVm06NewSiteCommand extends Command
{
    protected $signature = 'nettt:vm06-new-site
        {domain : Full domain to deploy to (e.g. www.nettt.nl or nettt.n3ttt.nl)}
        {slug : Project slug, lowercase letters/numbers/hyphens only (e.g. nettt)}
        {--dry-run : Show all steps without executing them}';

    protected $description = 'Create a new site on vm06 with Envoyer deployment';

    private bool $dryRun = false;

    private array $completedSteps = [];

    public function handle(EnvoyerService $envoyer, RemoteConnection $remote): int
    {
        $this->dryRun = (bool) $this->option('dry-run');

        if ($this->dryRun) {
            warning('DRY-RUN MODE — no changes will be made');
            $this->newLine();
        }

        $domain = (string) $this->argument('domain');
        $slug = (string) $this->argument('slug');

        if (! preg_match('/^[a-z0-9-]+$/', $slug)) {
            error('Invalid slug: only lowercase letters, numbers and hyphens are allowed.');

            return self::FAILURE;
        }

        if (empty(config('nettt-tools.envoyer.token'))) {
            error('ENVOYER_API_TOKEN is not set in your .env file.');

            return self::FAILURE;
        }

        $repository = text(
            label: 'Bitbucket repository',
            default: "nettt/{$slug}.git",
            required: true,
        );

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

        $phpVersion = select(
            label: 'PHP version',
            options: ['php85' => 'PHP 8.5', 'php83' => 'PHP 8.3'],
            default: 'php85',
        );

        $isLaravel = $projectType === 'laravel';
        $createDatabase = $isLaravel || confirm(label: 'Create database?', default: true);

        if ($isLaravel) {
            info('Laravel project: database is always created.');
        }

        $dbName = $createDatabase ? "{$slug}_cms" : null;
        $deploymentPath = "/srv/www/sites/{$domain}";

        $this->newLine();
        info('=== Overview ===');
        $this->table(
            ['Setting', 'Value'],
            [
                ['Project slug', $slug],
                ['Project type', $projectType],
                ['Domain', $domain],
                ['Repository', $repository],
                ['Branch', $branch],
                ['PHP version', $phpVersion],
                ['Database', $createDatabase ? "Yes ({$dbName})" : 'No'],
                ['Deployment path', $deploymentPath],
            ],
        );

        $this->newLine();
        info('=== Pre-flight checks ===');

        if (! $this->preFlightChecks($remote, $envoyer, $domain, $repository)) {
            return self::FAILURE;
        }

        if ($this->dryRun) {
            $this->printDryRunSummary($domain, $slug, $dbName, $repository, $deploymentPath, $createDatabase);

            return self::SUCCESS;
        }

        $this->newLine();
        info('=== Server Setup ===');

        $dbCredentials = null;

        if (! $this->setupServer($remote, $domain, $slug, $createDatabase, $dbName, $dbCredentials)) {
            $this->showCompletedSteps();

            return self::FAILURE;
        }

        $this->newLine();
        info('=== Envoyer Setup ===');

        $envoyerData = $this->setupEnvoyer($envoyer, $remote, $slug, $repository, $branch, $phpVersion, $deploymentPath);

        if ($envoyerData === null) {
            $this->showCompletedSteps();

            return self::FAILURE;
        }

        $projectData = $envoyerData['project'];
        $serverData = $envoyerData['server'];

        $this->newLine();
        info('=== Environment ===');

        if (! $this->setupEnvironment($envoyer, $projectData, $serverData, $domain, $dbCredentials)) {
            $this->showCompletedSteps();

            return self::FAILURE;
        }

        $this->newLine();
        info('=== Local .env ===');
        $this->updateLocalEnvFile('REMOTE_SITE_FOLDER', $domain);

        $this->newLine();
        info('=== First Deployment ===');
        $this->runFirstDeployment($envoyer, $projectData);

        $this->newLine();
        $this->enableAutoDeploy($envoyer, $projectData);

        $this->newLine();
        info('=== Content Push ===');
        warning('Waiting for first deployment to finish...');

        if (confirm('Push local content to production? (database + files)')) {
            $this->pushContent($projectType);
        }

        $this->newLine();
        info('=== Summary ===');
        $this->showSummary($domain, $projectData, $dbCredentials);

        return self::SUCCESS;
    }

    private function printDryRunSummary(string $domain, string $slug, ?string $dbName, string $repository, string $deploymentPath, bool $createDatabase): void
    {
        $this->newLine();
        info('=== Dry-run summary ===');
        info('The following steps would be executed:');
        info("1. Server: sudo sh /home/nettt/addsite.sh {$domain} {$slug}");
        if ($createDatabase) {
            info("2. Server: sudo sh /home/nettt/create-db.sh {$dbName}");
        }
        info('3. Envoyer: Create project with repo '.$repository);
        info("4. Envoyer: Add server VM06 with path {$deploymentPath}");
        info('5. Server: Add Envoyer SSH key to authorized_keys');
        info('6. Envoyer: Create deployment hooks (deploy + optimize)');
        info('7. Envoyer: Set environment variables from local .env');
        info('8. Local: Set REMOTE_SITE_FOLDER in .env and .env.example');
        info('9. Envoyer: Start first deployment');
        info('10. Envoyer: Enable push-to-deploy');
        $this->newLine();
        info('Dry-run completed. No changes were made.');
    }

    private function preFlightChecks(RemoteConnection $remote, EnvoyerService $envoyer, string $domain, string $repository): bool
    {
        info('Testing SSH connection to vm06...');
        if (! $remote->testConnection()) {
            error('Cannot establish SSH connection to vm06. Check your SSH configuration.');

            return false;
        }
        $this->line('  ✓ SSH connection works');

        info("Checking if {$domain} already exists on vm06...");
        if ($this->remoteDirectoryExists($remote, "/srv/www/sites/{$domain}")) {
            error("Domain {$domain} already exists on vm06. Choose a different name.");

            return false;
        }
        $this->line("  ✓ {$domain} does not exist on server yet");

        info('Checking if project already exists in Envoyer...');

        try {
            $existing = $envoyer->findProjectByRepository($repository);
            if ($existing !== null) {
                error("Repository {$repository} already exists in Envoyer as project \"{$existing['name']}\" (ID: {$existing['id']}).");

                return false;
            }
            $this->line('  ✓ Project does not exist in Envoyer yet');
        } catch (EnvoyerApiException $e) {
            error('Cannot reach Envoyer: '.$e->getMessage());

            return false;
        }

        $this->newLine();
        $this->line('✓ All pre-flight checks passed');

        return true;
    }

    private function remoteDirectoryExists(RemoteConnection $remote, string $path): bool
    {
        $result = $remote->executeRemoteCommand("test -d {$path} && echo 'EXISTS' || echo 'NOT_FOUND'");

        return str_contains($result->output(), 'EXISTS');
    }

    private function setupServer(RemoteConnection $remote, string $domain, string $slug, bool $createDatabase, ?string $dbName, ?array &$dbCredentials): bool
    {
        info("Creating site on vm06: {$domain}...");
        $result = $remote->executeRemoteCommand("sudo sh /home/nettt/addsite.sh {$domain} {$slug}");

        $this->line($result->output());

        if (! $result->successful()) {
            error("Failed to create site (exit code {$result->exitCode()}):");
            if ($result->errorOutput()) {
                $this->line($result->errorOutput());
            }

            return false;
        }

        $this->line("✓ Site {$domain} created");
        $this->completedSteps[] = "Site {$domain} created on vm06";

        if ($createDatabase && $dbName !== null) {
            $this->newLine();
            info("Creating database: {$dbName}...");
            $result = $remote->executeRemoteCommand("sudo sh /home/nettt/create-db.sh {$dbName}");

            $output = $result->output();
            $this->line($output);

            if (! $result->successful()) {
                warning('Failed to create database. This can be done manually later.');
                if ($result->errorOutput()) {
                    $this->line($result->errorOutput());
                }
            } else {
                $dbCredentials = $this->parseDatabaseCredentials($output);
                $this->line("✓ Database {$dbName} created");
                $this->completedSteps[] = "Database {$dbName} created";
            }
        }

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
        string $branch,
        string $phpVersion,
        string $deploymentPath,
    ): ?array {
        try {
            info("Creating project in Envoyer: {$slug}...");
            $projectData = $envoyer->createProject($slug, $repository, $branch);
            $this->line("  Project ID: {$projectData['id']}");
            $this->line('✓ Project created in Envoyer');
            $this->completedSteps[] = "Envoyer project \"{$slug}\" created (ID: {$projectData['id']})";

            $this->newLine();
            info('Adding server VM06 to project...');
            $serverData = $envoyer->addServer($projectData['id'], $deploymentPath, $phpVersion);
            $this->line("  Server ID: {$serverData['id']}");
            $this->line('✓ Server VM06 added');
            $this->completedSteps[] = "Server VM06 added (ID: {$serverData['id']})";

            $this->newLine();
            info('Retrieving SSH key from Envoyer...');
            $publicKey = $envoyer->getServerPublicKey($projectData['id'], $serverData['id']);
            $this->line('  Key retrieved ('.substr($publicKey, 0, 40).'...)');

            $this->newLine();
            info('Adding SSH key to vm06 authorized_keys...');
            $escapedKey = str_replace('"', '\\"', $publicKey);
            $result = $remote->executeRemoteCommand("echo \"{$escapedKey}\" >> /home/nettt/.ssh/authorized_keys");

            if (! $result->successful()) {
                error('Failed to add SSH key:');
                $this->line($result->errorOutput());

                return null;
            }
            $this->line('✓ SSH key added to vm06');
            $this->completedSteps[] = 'Envoyer SSH key added to vm06';

            $this->newLine();
            info('Verifying server connection in Envoyer...');
            $envoyer->refreshServerConnection($projectData['id'], $serverData['id']);

            sleep(3);
            $serverCheck = $envoyer->getServer($projectData['id'], $serverData['id']);

            if ($serverCheck['connection_status'] === 'successful') {
                $this->line('✓ Server connection verified');
            } else {
                warning("Server connection status: {$serverCheck['connection_status']}");
                warning('Check the connection manually in Envoyer if it does not become "successful".');
            }

            $this->newLine();
            info('Creating deployment hooks...');
            $envoyer->createDeploymentHooks($projectData['id'], $serverData['id']);
            $this->line('✓ 2 deployment hooks created (deploy + optimize)');
            $this->completedSteps[] = 'Deployment hooks created';

            return ['project' => $projectData, 'server' => $serverData];
        } catch (EnvoyerApiException $e) {
            error('Envoyer API error: '.$e->getMessage());

            return null;
        }
    }

    private function setupEnvironment(
        EnvoyerService $envoyer,
        array $projectData,
        array $serverData,
        string $domain,
        ?array $dbCredentials,
    ): bool {
        $encryptionKey = text(
            label: 'Envoyer environment encryption key',
            default: 'test',
            required: true,
        );

        $envContent = $this->buildProductionEnv($domain, $dbCredentials);

        $this->newLine();
        info('Environment variables for Envoyer:');
        $this->line($envContent);

        try {
            $envoyer->updateEnvironment(
                $projectData['id'],
                $encryptionKey,
                $envContent,
                [$serverData['id']],
            );
            $this->line('✓ Environment variables set in Envoyer');
            $this->completedSteps[] = 'Environment variables configured in Envoyer';

            return true;
        } catch (EnvoyerApiException $e) {
            error('Failed to set environment: '.$e->getMessage());

            return false;
        }
    }

    private function buildProductionEnv(string $domain, ?array $dbCredentials): string
    {
        $localEnvPath = base_path('.env');

        if (! File::exists($localEnvPath)) {
            return $this->buildMinimalProductionEnv($domain, $dbCredentials);
        }

        $skipPrefixes = [
            'DEBUGBAR_', 'TELESCOPE_', 'IGNITION_', 'VITE_', 'MIX_',
            'ENVOYER_API_TOKEN', 'HERD_', 'REVERB_',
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

        $result = [];

        foreach (explode("\n", File::get($localEnvPath)) as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $equalsPos = strpos($trimmed, '=');
            if ($equalsPos === false) {
                continue;
            }

            $key = substr($trimmed, 0, $equalsPos);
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

    private function runFirstDeployment(EnvoyerService $envoyer, array $projectData): void
    {
        try {
            info('Starting deployment...');
            $deployment = $envoyer->deploy($projectData['id']);
            $this->line("  Deployment ID: {$deployment['id']}");
            info("Deployment started. Check status at: https://envoyer.io/projects/{$projectData['id']}");
            $this->completedSteps[] = "First deployment started (ID: {$deployment['id']})";
        } catch (EnvoyerApiException $e) {
            warning('Failed to start deployment: '.$e->getMessage());
            warning('Start the deployment manually via Envoyer.');
        }
    }

    private function pushContent(string $projectType): void
    {
        $strategy = app(SyncStrategy::class);
        $type = ProjectType::from($projectType);

        if ($type->isLaravel()) {
            info('Pushing database to production...');
            $dbResult = $strategy->pushDatabase();

            if ($dbResult === 0) {
                $this->line('✓ Database pushed to production');
                $this->completedSteps[] = 'Database pushed to production';
            } else {
                warning('Failed to push database.');
            }
        }

        info('Pushing files to production...');
        $assetResult = $strategy->pushAssets($type);

        if ($assetResult === 0) {
            $this->line('✓ Files pushed to production');
            $this->completedSteps[] = 'Files pushed to production';
        } else {
            warning('Failed to push files.');
        }
    }

    private function enableAutoDeploy(EnvoyerService $envoyer, array $projectData): void
    {
        try {
            $envoyer->enablePushToDeploy($projectData['id']);
            $this->line('✓ Push-to-deploy enabled');
            $this->completedSteps[] = 'Push-to-deploy enabled';
        } catch (EnvoyerApiException $e) {
            warning('Failed to enable push-to-deploy: '.$e->getMessage());
            warning('Enable this manually in Envoyer under Project Settings > Source Control.');
        }
    }

    private function showSummary(string $domain, ?array $projectData, ?array $dbCredentials): void
    {
        $rows = [
            ['Site URL', "https://{$domain}"],
        ];

        if ($projectData !== null) {
            $rows[] = ['Envoyer project', "https://envoyer.io/projects/{$projectData['id']}"];
        }

        if ($dbCredentials !== null) {
            $rows[] = ['Database', $dbCredentials['database']];
            $rows[] = ['DB user', $dbCredentials['username']];
            $rows[] = ['DB password', $dbCredentials['password']];
        }

        $this->table(['', ''], $rows);

        $this->newLine();
        info('Completed steps:');
        foreach ($this->completedSteps as $i => $step) {
            $this->line(sprintf('  %d. %s', $i + 1, $step));
        }
    }

    private function showCompletedSteps(): void
    {
        if (empty($this->completedSteps)) {
            return;
        }

        $this->newLine();
        warning('The following steps have already been executed:');
        foreach ($this->completedSteps as $i => $step) {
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

            $content = File::get($path);

            if (preg_match("/^{$key}=.*/m", $content)) {
                $content = preg_replace("/^{$key}=.*/m", "{$key}={$value}", $content);
            } else {
                $content = rtrim($content, "\n")."\n{$key}={$value}\n";
            }

            File::put($path, $content);
            $this->line("✓ {$key}={$value} set in {$file}");
        }

        $this->completedSteps[] = "{$key}={$value} set in local .env";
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
