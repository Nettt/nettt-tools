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
use function Laravel\Prompts\text;
use function Laravel\Prompts\warning;

final class NetttDomainCommand extends Command
{
    protected $signature = 'nettt:vm06-change-domain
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

        // 1. Gather info
        $oldDomain = text(
            label: 'Current domain',
            placeholder: 'desaer.n3ttt.nl',
            required: true,
        );

        $newDomain = text(
            label: 'New domain',
            placeholder: 'www.desaer.be',
            required: true,
        );

        $oldPath = "/srv/www/sites/{$oldDomain}";
        $newPath = "/srv/www/sites/{$newDomain}";

        // 2. Pre-flight checks
        $this->newLine();
        info('=== Pre-flight checks ===');

        info('Testing SSH connection to vm06...');
        if (! $remote->testConnection()) {
            error('Cannot establish SSH connection to vm06.');

            return self::FAILURE;
        }
        $this->line('  ✓ SSH connection works');

        info("Checking if {$oldDomain} exists on vm06...");
        $result = $remote->executeRemoteCommand("test -d {$oldPath} && echo 'EXISTS' || echo 'NOT_FOUND'");

        if (! str_contains($result->output(), 'EXISTS')) {
            error("{$oldDomain} does not exist on vm06. Check the domain name.");

            return self::FAILURE;
        }
        $this->line("  ✓ {$oldDomain} exists on server");

        info("Checking if {$newDomain} already exists on vm06...");
        $result = $remote->executeRemoteCommand("test -d {$newPath} && echo 'EXISTS' || echo 'NOT_FOUND'");

        if (str_contains($result->output(), 'EXISTS')) {
            error("{$newDomain} already exists on vm06. Choose a different domain.");

            return self::FAILURE;
        }
        $this->line("  ✓ {$newDomain} does not exist on server yet");

        // Find Envoyer project
        $envoyerProject = null;
        $envoyerServer = null;

        $token = config('nettt-tools.envoyer.token');
        if (! empty($token)) {
            info("Searching for Envoyer project for {$oldDomain}...");

            try {
                $envoyerProject = $envoyer->findProjectByDeploymentPath($oldPath);

                if ($envoyerProject !== null) {
                    $this->line("  ✓ Envoyer project found: \"{$envoyerProject['name']}\" (ID: {$envoyerProject['id']})");

                    foreach ($envoyerProject['servers'] as $server) {
                        if (rtrim($server['deployment_path'], '/') === rtrim($oldPath, '/')) {
                            $envoyerServer = $server;

                            break;
                        }
                    }
                } else {
                    warning("  No Envoyer project found for {$oldPath}. Envoyer will not be updated.");
                }
            } catch (EnvoyerApiException $e) {
                warning('  Cannot reach Envoyer: '.$e->getMessage());
            }
        } else {
            warning('  ENVOYER_API_TOKEN not set — skipping Envoyer.');
        }

        $this->newLine();
        $this->line('✓ All pre-flight checks passed');

        // Dry-run summary
        if ($this->dryRun) {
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

            return self::SUCCESS;
        }

        // 3. Overview & confirmation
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

        // 5. Server changes
        $this->newLine();
        info('=== Server Changes ===');
        info("Changing domain on vm06: {$oldDomain} → {$newDomain}...");

        $result = $remote->executeRemoteCommand("sudo sh /home/nettt/change-domain.sh {$oldDomain} {$newDomain}");

        $this->line($result->output());

        if (! $result->successful()) {
            error("Failed to change domain (exit code {$result->exitCode()}):");
            if ($result->errorOutput()) {
                $this->line($result->errorOutput());
            }
            $this->showCompletedSteps();

            return self::FAILURE;
        }

        $this->line('✓ Domain changed on server');
        $this->completedSteps[] = "Domain changed on server: {$oldDomain} → {$newDomain}";

        // 6. Envoyer update
        if ($envoyerProject !== null && $envoyerServer !== null) {
            $this->newLine();
            info('=== Envoyer Update ===');

            try {
                info('Updating deployment path...');
                $envoyer->updateServer($envoyerProject['id'], $envoyerServer['id'], [
                    'name' => $envoyerServer['name'],
                    'connectAs' => $envoyerServer['connect_as'],
                    'host' => $envoyerServer['ip_address'],
                    'port' => $envoyerServer['port'],
                    'phpVersion' => $envoyerServer['php_version'],
                    'receivesCodeDeployments' => $envoyerServer['receives_code_deployments'],
                    'deploymentPath' => $newPath,
                ]);
                $this->line("  ✓ Deployment path: {$newPath}");
                $this->completedSteps[] = "Envoyer deployment path updated to {$newPath}";

                info('Updating monitor URL...');
                $envoyer->updateProject($envoyerProject['id'], [
                    'name' => $envoyerProject['name'],
                    'monitor' => "https://{$newDomain}",
                ]);
                $this->line("  ✓ Monitor URL: https://{$newDomain}");
                $this->completedSteps[] = "Envoyer monitor URL updated to https://{$newDomain}";
            } catch (EnvoyerApiException $e) {
                warning('Envoyer update failed: '.$e->getMessage());
                warning('Update the deployment path and monitor URL manually in Envoyer.');
            }
        }

        // 7. Update local .env
        $this->newLine();
        info('=== Local .env ===');

        if (confirm('Update REMOTE_SITE_FOLDER in your local .env and .env.example?', default: true)) {
            $this->updateLocalEnvFile('REMOTE_SITE_FOLDER', $oldDomain, $newDomain);
        }

        $this->newLine();
        warning("Don't forget: Update REMOTE_SITE_FOLDER and APP_URL in the Envoyer environment too.");

        // 8. Summary
        $this->newLine();
        info('=== Summary ===');
        $this->showCompletedSteps();

        return self::SUCCESS;
    }

    private function updateLocalEnvFile(string $key, string $oldValue, string $newValue): void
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
