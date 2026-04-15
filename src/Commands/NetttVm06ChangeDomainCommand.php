<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Support\RemoteConnection;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\warning;

final class NetttVm06ChangeDomainCommand extends Command
{
    protected $signature = 'nettt:vm06-change-domain
        {old_domain : Current domain on vm06 (e.g. desaer.n3ttt.nl)}
        {new_domain : New domain to switch to (e.g. www.desaer.be)}
        {--dry-run : Show all steps without executing them}';

    protected $description = 'Change the domain of an existing project on vm06 and in Envoyer';

    private bool $dryRun = false;

    private array $completedSteps = [];

    public function handle(EnvoyerService $envoyer, RemoteConnection $remote): int
    {
        $this->dryRun = (bool) $this->option('dry-run');

        if ($this->dryRun) {
            warning('DRY-RUN MODE — no changes will be made');
            $this->newLine();
        }

        $oldDomain = (string) $this->argument('old_domain');
        $newDomain = (string) $this->argument('new_domain');

        $oldPath = "/srv/www/sites/{$oldDomain}";
        $newPath = "/srv/www/sites/{$newDomain}";

        $this->newLine();
        info('=== Pre-flight checks ===');

        if (! $this->checkServerState($remote, $oldDomain, $newDomain, $oldPath, $newPath)) {
            return self::FAILURE;
        }

        [$envoyerProject, $envoyerServer] = $this->findEnvoyerProject($envoyer, $oldDomain, $oldPath);

        $this->newLine();
        $this->line('✓ All pre-flight checks passed');

        if ($this->dryRun) {
            $this->printDryRunSummary($oldDomain, $newDomain, $oldPath, $newPath, $envoyerProject, $envoyerServer);

            return self::SUCCESS;
        }

        $this->newLine();
        info('=== Changes ===');
        $this->table(
            ['Component', 'From', 'To'],
            [
                ['Domain', $oldDomain, $newDomain],
                ['Directory', $oldPath, $newPath],
                ['Nginx config', "{$oldDomain}.conf", "{$newDomain}.conf"],
                ['PHP-FPM config', "{$oldDomain}.conf", "{$newDomain}.conf"],
                ['SSL certificate', $oldDomain, $newDomain],
            ],
        );

        if (! confirm('Are you sure you want to change the domain?')) {
            warning('Domain change cancelled.');

            return self::FAILURE;
        }

        $this->newLine();
        info('=== Server Changes ===');

        if (! $this->changeDomainOnServer($remote, $oldDomain, $newDomain)) {
            $this->showCompletedSteps();

            return self::FAILURE;
        }

        if ($envoyerProject !== null && $envoyerServer !== null) {
            $this->newLine();
            info('=== Envoyer Update ===');
            $this->updateEnvoyer($envoyer, $envoyerProject, $envoyerServer, $newDomain, $newPath);
        }

        $this->newLine();
        info('=== Local .env ===');

        if (confirm('Update REMOTE_SITE_FOLDER in your local .env and .env.example?', default: true)) {
            $this->updateLocalEnvFile('REMOTE_SITE_FOLDER', $newDomain);
        }

        $this->newLine();
        warning("Don't forget: Update REMOTE_SITE_FOLDER and APP_URL in the Envoyer environment too.");

        $this->newLine();
        info('=== Summary ===');
        $this->showCompletedSteps();

        return self::SUCCESS;
    }

    private function checkServerState(RemoteConnection $remote, string $oldDomain, string $newDomain, string $oldPath, string $newPath): bool
    {
        info('Testing SSH connection to vm06...');
        if (! $remote->testConnection()) {
            error('Cannot establish SSH connection to vm06.');

            return false;
        }
        $this->line('  ✓ SSH connection works');

        info("Checking if {$oldDomain} exists on vm06...");
        if (! $this->remoteDirectoryExists($remote, $oldPath)) {
            error("{$oldDomain} does not exist on vm06. Check the domain name.");

            return false;
        }
        $this->line("  ✓ {$oldDomain} exists on server");

        info("Checking if {$newDomain} already exists on vm06...");
        if ($this->remoteDirectoryExists($remote, $newPath)) {
            error("{$newDomain} already exists on vm06. Choose a different domain.");

            return false;
        }
        $this->line("  ✓ {$newDomain} does not exist on server yet");

        return true;
    }

    private function remoteDirectoryExists(RemoteConnection $remote, string $path): bool
    {
        $result = $remote->executeRemoteCommand("test -d {$path} && echo 'EXISTS' || echo 'NOT_FOUND'");

        return str_contains($result->output(), 'EXISTS');
    }

    /**
     * @return array{0: array|null, 1: array|null}
     */
    private function findEnvoyerProject(EnvoyerService $envoyer, string $oldDomain, string $oldPath): array
    {
        $token = config('nettt-tools.envoyer.token');

        if (empty($token)) {
            warning('  ENVOYER_API_TOKEN not set — skipping Envoyer.');

            return [null, null];
        }

        info("Searching for Envoyer project for {$oldDomain}...");

        try {
            $project = $envoyer->findProjectByDeploymentPath($oldPath);
        } catch (EnvoyerApiException $e) {
            warning('  Cannot reach Envoyer: '.$e->getMessage());

            return [null, null];
        }

        if ($project === null) {
            warning("  No Envoyer project found for {$oldPath}. Envoyer will not be updated.");

            return [null, null];
        }

        $this->line("  ✓ Envoyer project found: \"{$project['name']}\" (ID: {$project['id']})");

        foreach ($project['servers'] as $server) {
            if (rtrim($server['deployment_path'], '/') === rtrim($oldPath, '/')) {
                return [$project, $server];
            }
        }

        return [$project, null];
    }

    private function printDryRunSummary(string $oldDomain, string $newDomain, string $oldPath, string $newPath, ?array $envoyerProject, ?array $envoyerServer): void
    {
        $this->newLine();
        info('=== Dry-run summary ===');
        info('The following steps would be executed:');
        info("1. Server: sudo sh /home/nettt/change-domain.sh {$oldDomain} {$newDomain}");
        info("   - Directory: {$oldPath} → {$newPath}");
        info('   - Nginx, PHP-FPM, SSL, cron will be updated');
        if ($envoyerProject !== null && $envoyerServer !== null) {
            info("2. Envoyer: Update deployment path to {$newPath}");
            info("3. Envoyer: Update monitor URL to https://{$newDomain}");
        }
        info('4. Local: Update REMOTE_SITE_FOLDER in .env and .env.example');
        $this->newLine();
        info('Dry-run completed. No changes were made.');
    }

    private function changeDomainOnServer(RemoteConnection $remote, string $oldDomain, string $newDomain): bool
    {
        info("Changing domain on vm06: {$oldDomain} → {$newDomain}...");

        $result = $remote->executeRemoteCommand("sudo sh /home/nettt/change-domain.sh {$oldDomain} {$newDomain}");

        $this->line($result->output());

        if (! $result->successful()) {
            error("Failed to change domain (exit code {$result->exitCode()}):");
            if ($result->errorOutput()) {
                $this->line($result->errorOutput());
            }

            return false;
        }

        $this->line('✓ Domain changed on server');
        $this->completedSteps[] = "Domain changed on server: {$oldDomain} → {$newDomain}";

        return true;
    }

    private function updateEnvoyer(EnvoyerService $envoyer, array $project, array $server, string $newDomain, string $newPath): void
    {
        try {
            info('Updating deployment path...');
            $envoyer->updateServer($project['id'], $server['id'], [
                'name' => $server['name'],
                'connectAs' => $server['connect_as'],
                'host' => $server['ip_address'],
                'port' => $server['port'],
                'phpVersion' => $server['php_version'],
                'receivesCodeDeployments' => $server['receives_code_deployments'],
                'deploymentPath' => $newPath,
            ]);
            $this->line("  ✓ Deployment path: {$newPath}");
            $this->completedSteps[] = "Envoyer deployment path updated to {$newPath}";

            info('Updating monitor URL...');
            $envoyer->updateProject($project['id'], [
                'name' => $project['name'],
                'monitor' => "https://{$newDomain}",
            ]);
            $this->line("  ✓ Monitor URL: https://{$newDomain}");
            $this->completedSteps[] = "Envoyer monitor URL updated to https://{$newDomain}";
        } catch (EnvoyerApiException $e) {
            warning('Envoyer update failed: '.$e->getMessage());
            warning('Update the deployment path and monitor URL manually in Envoyer.');
        }
    }

    private function updateLocalEnvFile(string $key, string $newValue): void
    {
        foreach (['.env', '.env.example'] as $file) {
            $path = base_path($file);

            if (! File::exists($path)) {
                continue;
            }

            $content = File::get($path);

            if (preg_match("/^{$key}=.*/m", $content)) {
                $content = preg_replace("/^{$key}=.*/m", "{$key}={$newValue}", $content);
                File::put($path, $content);
                $this->line("✓ {$key} updated in {$file}");
            }
        }

        $this->completedSteps[] = 'REMOTE_SITE_FOLDER updated in local .env';
    }

    private function showCompletedSteps(): void
    {
        if (empty($this->completedSteps)) {
            return;
        }

        info('Completed steps:');
        foreach ($this->completedSteps as $i => $step) {
            $this->line(sprintf('  %d. %s', $i + 1, $step));
        }
    }
}
