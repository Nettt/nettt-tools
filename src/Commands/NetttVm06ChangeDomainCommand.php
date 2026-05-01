<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Support\RemoteConnection;
use Nettt\NetttTools\Support\Vm06SiteState;
use RuntimeException;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\text;
use function Laravel\Prompts\warning;

final class NetttVm06ChangeDomainCommand extends Command
{
    protected $signature = 'nettt:vm06-change-domain
        {old_domain : Current domain on vm06 (e.g. desaer.n3ttt.nl)}
        {new_domain : New domain to switch to (e.g. www.desaer.be)}
        {--dry-run : Show all steps without executing them}
        {--force-reset : Discard any local resume state before starting}';

    protected $description = 'Change the domain of an existing project on vm06 and in Envoyer';

    private const STATE_FILENAME = '.nettt-vm06-domain-change-state.json';

    private bool $dryRun = false;

    private Vm06SiteState $state;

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

        if ($this->option('force-reset') && ! $this->dryRun) {
            $existing = base_path(self::STATE_FILENAME);
            if (File::exists($existing)) {
                File::delete($existing);
                warning('Local resume state cleared (--force-reset).');
            }
        }

        try {
            $this->state = Vm06SiteState::load($newDomain, $newDomain, self::STATE_FILENAME);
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

        if ($this->state->isFresh() && ! confirm('Are you sure you want to change the domain?')) {
            warning('Domain change cancelled.');

            return self::FAILURE;
        }

        $this->newLine();
        info('=== Server Changes ===');

        if (! $this->changeDomainOnServer($remote, $oldDomain, $newDomain)) {
            return $this->failureExit('server changes');
        }

        if ($envoyerProject !== null && $envoyerServer !== null) {
            $this->newLine();
            info('=== Envoyer Update ===');
            $this->updateEnvoyer($envoyer, $envoyerProject, $envoyerServer, $newDomain, $newPath);

            $this->newLine();
            info('=== Envoyer Environment ===');
            $this->updateEnvoyerEnvironment($envoyer, $envoyerProject, $envoyerServer, $newDomain);
        }

        $this->newLine();
        info('=== Local .env ===');

        if (! $this->state->isCompleted(Vm06SiteState::STEP_LOCAL_ENV_UPDATED)
            && confirm('Update REMOTE_SITE_FOLDER in your local .env and .env.example?', default: true)) {
            $this->updateLocalEnvFile('REMOTE_SITE_FOLDER', $newDomain);
            $this->state->markCompleted(Vm06SiteState::STEP_LOCAL_ENV_UPDATED);
        }

        if ($envoyerProject !== null) {
            $this->newLine();
            info('=== Trigger Deploy ===');
            $this->triggerDeploy($envoyer, $envoyerProject);
        }

        $this->newLine();
        info('=== Summary ===');
        $this->showCompletedSteps();

        $this->state->delete();
        info('Resume state cleared. Domain change complete.');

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

    private function checkServerState(RemoteConnection $remote, string $oldDomain, string $newDomain, string $oldPath, string $newPath): bool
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

        $alreadyChanged = $this->state->isCompleted(Vm06SiteState::STEP_DOMAIN_CHANGED_ON_SERVER);

        info("Checking if {$oldDomain} exists on vm06...");
        $oldExists = $this->remoteDirectoryExists($remote, $oldPath);

        if (! $oldExists && ! $alreadyChanged) {
            error("{$oldDomain} does not exist on vm06. Check the domain name.");

            return false;
        }
        $this->line($oldExists ? "  ✓ {$oldDomain} exists on server" : "  ✓ {$oldDomain} already moved (resume)");

        info("Checking if {$newDomain} already exists on vm06...");
        $newExists = $this->remoteDirectoryExists($remote, $newPath);

        if ($newExists) {
            if ($alreadyChanged) {
                $this->line("  ✓ {$newDomain} already in place (resume)");
            } else {
                warning("Directory {$newPath} exists but no local resume state.");
                if (! confirm('Treat domain change as already done on server and continue?', default: false)) {
                    error("Aborted. Choose a different new domain or remove {$newPath} on vm06.");

                    return false;
                }
                $this->state->markCompleted(Vm06SiteState::STEP_DOMAIN_CHANGED_ON_SERVER);
                $this->line("  ✓ {$newDomain} accepted as completed");
            }
        } else {
            $this->line("  ✓ {$newDomain} does not exist on server yet");
        }

        if (! $alreadyChanged && ! $this->checkDnsPointsToServer($remote, $newDomain)) {
            return false;
        }

        return true;
    }

    private function checkDnsPointsToServer(RemoteConnection $remote, string $newDomain): bool
    {
        info("Checking DNS for {$newDomain}...");

        $result = $remote->executeRemoteCommand(sprintf(
            'echo "SERVER=$(curl -4 -s https://ifconfig.me)"; echo "DOMAIN=$(dig +short %s A | paste -sd , -)"',
            escapeshellarg($newDomain),
        ));

        if (! $result->successful()) {
            error('Could not run DNS check on vm06.');

            return false;
        }

        $serverIp = '';
        $domainIps = '';
        foreach (explode("\n", trim($result->output())) as $line) {
            if (str_starts_with($line, 'SERVER=')) {
                $serverIp = substr($line, 7);
            } elseif (str_starts_with($line, 'DOMAIN=')) {
                $domainIps = substr($line, 7);
            }
        }

        if ($serverIp === '') {
            error('Could not determine the public IPv4 address of vm06.');

            return false;
        }

        $matches = in_array($serverIp, array_filter(array_map('trim', explode(',', $domainIps))), true);

        if (! $matches) {
            error(sprintf(
                "%s points to '%s', not to vm06 (%s).",
                $newDomain,
                $domainIps !== '' ? $domainIps : '<no A record>',
                $serverIp,
            ));
            $this->line('  Update the DNS A-record to point to vm06 first, then re-run this command.');

            return false;
        }

        $this->line("  ✓ {$newDomain} resolves to vm06 ({$serverIp})");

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
            info("4. Envoyer: Update environment APP_URL=https://{$newDomain} and REMOTE_SITE_FOLDER={$newDomain}");
        }
        info('5. Local: Update REMOTE_SITE_FOLDER in .env and .env.example');
        if ($envoyerProject !== null) {
            info('6. Envoyer: Trigger a fresh deploy (runs deploy + optimize hooks)');
        }
        $this->newLine();
        info('Dry-run completed. No changes were made.');
    }

    private function changeDomainOnServer(RemoteConnection $remote, string $oldDomain, string $newDomain): bool
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_DOMAIN_CHANGED_ON_SERVER)) {
            $this->line('✓ Domain already changed on server (resume)');

            return true;
        }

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

        $this->state->markCompleted(Vm06SiteState::STEP_DOMAIN_CHANGED_ON_SERVER);
        $this->line('✓ Domain changed on server');

        return true;
    }

    private function updateEnvoyer(EnvoyerService $envoyer, array $project, array $server, string $newDomain, string $newPath): void
    {
        if (! $this->state->isCompleted(Vm06SiteState::STEP_ENVOYER_PATH_UPDATED)) {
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
                $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_PATH_UPDATED);
                $this->line("  ✓ Deployment path: {$newPath}");
            } catch (EnvoyerApiException $e) {
                warning('Envoyer path update failed: '.$e->getMessage());
                warning('Update the deployment path manually in Envoyer.');

                return;
            }
        } else {
            $this->line('  ✓ Deployment path already updated (resume)');
        }

        if ($this->state->isCompleted(Vm06SiteState::STEP_ENVOYER_MONITOR_UPDATED)) {
            $this->line('  ✓ Monitor URL already updated (resume)');

            return;
        }

        try {
            info('Updating monitor URL...');
            $envoyer->updateProject($project['id'], [
                'name' => $project['name'],
                'monitor' => "https://{$newDomain}",
            ]);
            $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_MONITOR_UPDATED);
            $this->line("  ✓ Monitor URL: https://{$newDomain}");
        } catch (EnvoyerApiException $e) {
            warning('Envoyer monitor update failed: '.$e->getMessage());
            warning('Update the monitor URL manually in Envoyer.');
        }
    }

    private function updateEnvoyerEnvironment(EnvoyerService $envoyer, array $project, array $server, string $newDomain): void
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_ENVOYER_ENV_UPDATED)) {
            $this->line('  ✓ Envoyer environment already updated (resume)');

            return;
        }

        $encryptionKey = text(
            label: 'Envoyer environment encryption key',
            default: 'test',
            required: true,
        );

        try {
            $current = $envoyer->getEnvironment((int) $project['id'], $encryptionKey);
        } catch (EnvoyerApiException $e) {
            warning('Failed to fetch Envoyer environment: '.$e->getMessage());
            warning("Update APP_URL and REMOTE_SITE_FOLDER manually in Envoyer for {$newDomain}.");

            return;
        }

        if ($current === '') {
            warning('Envoyer environment is empty — nothing to update.');

            return;
        }

        $updated = $this->replaceEnvKey($current, 'APP_URL', "https://{$newDomain}");
        $updated = $this->replaceEnvKey($updated, 'REMOTE_SITE_FOLDER', $newDomain);

        if ($updated === $current) {
            $this->line('  ✓ APP_URL and REMOTE_SITE_FOLDER already match the new domain');
            $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_ENV_UPDATED);

            return;
        }

        try {
            $envoyer->updateEnvironment(
                (int) $project['id'],
                $encryptionKey,
                $updated,
                [(int) $server['id']],
            );
            $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_ENV_UPDATED);
            $this->line("  ✓ APP_URL set to https://{$newDomain}");
            $this->line("  ✓ REMOTE_SITE_FOLDER set to {$newDomain}");
        } catch (EnvoyerApiException $e) {
            warning('Failed to update Envoyer environment: '.$e->getMessage());
            warning("Update APP_URL and REMOTE_SITE_FOLDER manually in Envoyer for {$newDomain}.");
        }
    }

    private function replaceEnvKey(string $contents, string $key, string $value): string
    {
        $pattern = '/^'.preg_quote($key, '/').'=.*/m';
        $replacement = $key.'='.$value;

        if (preg_match($pattern, $contents)) {
            return (string) preg_replace($pattern, $replacement, $contents, 1);
        }

        return rtrim($contents, "\n")."\n".$replacement."\n";
    }

    private function triggerDeploy(EnvoyerService $envoyer, array $project): void
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_REMOTE_DEPLOY_TRIGGERED)) {
            $this->line('  ✓ Deploy already triggered (resume)');

            return;
        }

        try {
            info('Triggering deploy in Envoyer...');
            $deployment = $envoyer->deploy((int) $project['id']);
            $this->state->markCompleted(Vm06SiteState::STEP_REMOTE_DEPLOY_TRIGGERED);
            if (isset($deployment['id'])) {
                $this->line("  ✓ Deployment started (ID: {$deployment['id']})");
            } else {
                $this->line('  ✓ Deployment started');
            }
            info("Watch progress at: https://envoyer.io/projects/{$project['id']}");
        } catch (EnvoyerApiException $e) {
            warning('Failed to trigger deploy: '.$e->getMessage());
            warning('Trigger a deploy manually in Envoyer to apply the new domain settings.');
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
    }

    private function showCompletedSteps(): void
    {
        $steps = $this->state->completedSteps();
        if ($steps === []) {
            return;
        }

        info('Completed steps:');
        foreach ($steps as $i => $step) {
            $this->line(sprintf('  %d. %s', $i + 1, $step));
        }
    }
}
