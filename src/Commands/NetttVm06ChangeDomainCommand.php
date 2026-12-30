<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Nettt\NetttTools\Enums\EnvironmentWriteResult;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Support\DevelopmentMail;
use Nettt\NetttTools\Support\EnvFile;
use Nettt\NetttTools\Support\EnvironmentApproval;
use Nettt\NetttTools\Support\EnvoyerAccess;
use Nettt\NetttTools\Support\ReleaseStacheCache;
use Nettt\NetttTools\Support\RemoteConnection;
use Nettt\NetttTools\Support\Vm06EnvoyerSetup;
use Nettt\NetttTools\Support\Vm06Hostnames;
use Nettt\NetttTools\Support\Vm06NginxConfig;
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
        {old_domain : Current domain on vm06, i.e. the site directory name (e.g. desaer.n3ttt.nl)}
        {new_domain : New domain. An apex domain always becomes www (desaer.be → www.desaer.be); subdomains stay as-is}
        {--alias=* : Extra hostname served by the same app, never www (e.g. --alias=store.craithlab.com)}
        {--dry-run : Show all steps without executing them}
        {--force : Skip the confirmation prompts (for non-interactive runs)}
        {--envoyer-key= : Envoyer environment encryption key, so the run does not prompt for it}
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

        $oldDomain = Vm06Hostnames::normalize((string) $this->argument('old_domain'));

        try {
            $hostnames = Vm06Hostnames::fromInput((string) $this->argument('new_domain'), $this->aliasOptions());
        } catch (InvalidArgumentException $e) {
            error($e->getMessage());

            return self::FAILURE;
        }

        $newDomain = $hostnames->canonical;

        if (! Vm06Hostnames::isValidHostname($oldDomain)) {
            error("\"{$oldDomain}\" is not a valid hostname.");

            return self::FAILURE;
        }

        if ($oldDomain === $newDomain) {
            error("{$oldDomain} is already the canonical domain. Use nettt:vm06-repair-hostnames to fix redirects or aliases.");

            return self::FAILURE;
        }

        $canAsk = ! $this->option('force') && EnvironmentApproval::canAsk($this->input->isInteractive());

        if (! (new EnvoyerAccess($this, $canAsk))->ensure($envoyer)) {
            return self::FAILURE;
        }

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

        if (! $this->checkServerState($remote, $oldDomain, $hostnames, $oldPath, $newPath)) {
            return self::FAILURE;
        }

        $livePath = $this->state->isCompleted(Vm06SiteState::STEP_DOMAIN_CHANGED_ON_SERVER) ? $newPath : $oldPath;
        $this->checkMailSettings($remote, $livePath);

        $nginxConfig = $this->buildNginxConfig($remote, $oldDomain, $hostnames);

        if ($nginxConfig === null && ! $this->state->isCompleted(Vm06SiteState::STEP_DOMAIN_CHANGED_ON_SERVER)) {
            return self::FAILURE;
        }

        try {
            [$envoyerProject, $envoyerServer] = $this->findEnvoyerProject($envoyer, $oldDomain, $oldPath, $newPath);
        } catch (EnvoyerApiException $e) {
            error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->line('✓ All pre-flight checks passed');

        if ($this->dryRun) {
            $this->printDryRunSummary($oldDomain, $hostnames, $oldPath, $newPath, $envoyerProject, $envoyerServer, $nginxConfig);

            return self::SUCCESS;
        }

        $this->newLine();
        info('=== Changes ===');
        $this->table(
            ['Component', 'From', 'To'],
            [
                ['Domain', $oldDomain, $newDomain],
                ['Redirects to canonical', '-', $hostnames->redirectHosts === [] ? '-' : implode(', ', $hostnames->redirectHosts)],
                ['Aliases (same app)', '-', $hostnames->aliases === [] ? '-' : implode(', ', $hostnames->aliases)],
                ['Directory', $oldPath, $newPath],
                ['Nginx config', "{$oldDomain}.conf", "{$newDomain}.conf"],
                ['PHP-FPM config', "{$oldDomain}.conf", "{$newDomain}.conf"],
                ['SSL certificate', $oldDomain, $newDomain],
            ],
        );

        if ($this->state->isFresh() && ! $this->option('force') && ! confirm('Are you sure you want to change the domain?')) {
            warning('Domain change cancelled.');

            return self::FAILURE;
        }

        $this->newLine();
        info('=== Server Changes ===');

        if (! $this->changeDomainOnServer($remote, $oldDomain, $hostnames, $nginxConfig)) {
            return $this->failureExit('server changes');
        }

        if (! $this->refreshServerApplication($remote, $newDomain, $newPath)) {
            return $this->failureExit('refreshing the application on the server');
        }

        if ($envoyerProject !== null && $envoyerServer !== null) {
            $this->newLine();
            info('=== Envoyer Update ===');
            $this->updateEnvoyer($envoyer, $envoyerProject, $envoyerServer, $newDomain, $newPath);

            $this->newLine();
            info('=== Envoyer Environment ===');

            if (! $this->updateEnvoyerEnvironment($envoyer, $envoyerProject, $envoyerServer, $newDomain)) {
                return $this->failureExit('the Envoyer environment');
            }
        }

        $this->newLine();
        info('=== Local .env ===');

        if (! $this->state->isCompleted(Vm06SiteState::STEP_LOCAL_ENV_UPDATED)
            && ($this->option('force') || confirm('Update REMOTE_SITE_FOLDER in your local .env and .env.example?', default: true))) {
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

    /**
     * Build the new nginx config from the current one, so site-specific
     * customisations in the application block survive the domain change.
     */
    private function buildNginxConfig(RemoteConnection $remote, string $oldDomain, Vm06Hostnames $hostnames): ?string
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_DOMAIN_CHANGED_ON_SERVER)) {
            return null;
        }

        $newDomain = $hostnames->canonical;

        info('Reading current nginx config...');
        $current = $remote->readRemoteFile("/etc/nginx/conf.d/{$oldDomain}.conf")
            ?? $remote->readRemoteFile("/etc/nginx/conf.d/{$newDomain}.conf");

        if ($current === null) {
            error("No nginx config found for {$oldDomain} (or {$newDomain}) in /etc/nginx/conf.d.");

            return null;
        }

        try {
            $certificateDirectory = Vm06NginxConfig::applicationBlock($current)->certificateDirectory() ?? $oldDomain;

            $config = Vm06NginxConfig::rebuild($current, $hostnames, [
                "/srv/www/sites/{$oldDomain}/" => "/srv/www/sites/{$newDomain}/",
                "/etc/dehydrated/certs/{$certificateDirectory}/" => "/etc/dehydrated/certs/{$newDomain}/",
            ]);
        } catch (RuntimeException $e) {
            error('Cannot rebuild the nginx config automatically: '.$e->getMessage());
            $this->line('  Fix the config on vm06 by hand first, then re-run this command.');

            return null;
        }

        $this->line('  ✓ New nginx config generated (application block kept, redirects regenerated)');

        return $config;
    }

    private function checkServerState(RemoteConnection $remote, string $oldDomain, Vm06Hostnames $hostnames, string $oldPath, string $newPath): bool
    {
        $newDomain = $hostnames->canonical;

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
        $oldExists = $remote->remoteDirectoryExists($oldPath);

        if (! $oldExists && ! $alreadyChanged) {
            error("{$oldDomain} does not exist on vm06. Check the domain name.");

            return false;
        }
        $this->line($oldExists ? "  ✓ {$oldDomain} exists on server" : "  ✓ {$oldDomain} already moved (resume)");

        info("Checking if {$newDomain} already exists on vm06...");
        $newExists = $remote->remoteDirectoryExists($newPath);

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

        if ($alreadyChanged) {
            return true;
        }

        foreach ($hostnames->certificateNames() as $hostname) {
            if (! $this->checkDnsPointsToServer($remote, $hostname)) {
                return false;
            }
        }

        return true;
    }

    private function checkMailSettings(RemoteConnection $remote, string $sitePath): void
    {
        $usesDevelopmentMail = DevelopmentMail::usesRemoteDevelopmentSmtp($remote, $sitePath.'/current');

        if ($usesDevelopmentMail === null) {
            $this->warn(__('De mailinstelling op vm06 kon niet worden gecontroleerd. Controleer de instelling voor de domeinwissel.'));

            return;
        }

        if ($usesDevelopmentMail) {
            $this->warn(__(DevelopmentMail::WARNING));
        }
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

    /**
     * An earlier run may already have moved the deployment path in Envoyer, so a
     * resumed run looks for the new path too.
     *
     *
     * @return array{0: array|null, 1: array|null}
     *
     * @throws EnvoyerApiException when the login is refused
     */
    private function findEnvoyerProject(EnvoyerService $envoyer, string $oldDomain, string $oldPath, string $newPath): array
    {
        info("Searching for Envoyer project for {$oldDomain}...");

        try {
            $sitePath = $oldPath;
            $project = $envoyer->findProjectByDeploymentPath($sitePath);

            if ($project === null && ! $this->state->isFresh()) {
                $sitePath = $newPath;
                $project = $envoyer->findProjectByDeploymentPath($sitePath);
            }
        } catch (EnvoyerApiException $e) {
            if ($e->needsLogin()) {
                throw $e;
            }

            warning('  Cannot reach Envoyer: '.$e->getMessage());

            return [null, null];
        }

        if ($project === null) {
            warning("  No Envoyer project found for {$oldPath}. Envoyer will not be updated.");

            return [null, null];
        }

        $this->line("  ✓ Envoyer project found: \"{$project['name']}\" (ID: {$project['id']})");

        foreach ($project['servers'] as $server) {
            if (rtrim($server['deployment_path'] ?? '', '/') === rtrim($sitePath, '/')) {
                $hostNotice = Vm06EnvoyerSetup::hostNotice($server);

                if ($hostNotice !== null) {
                    warning('  '.$hostNotice);
                }

                return [$project, $server];
            }
        }

        return [$project, null];
    }

    private function printDryRunSummary(string $oldDomain, Vm06Hostnames $hostnames, string $oldPath, string $newPath, ?array $envoyerProject, ?array $envoyerServer, ?string $nginxConfig): void
    {
        $newDomain = $hostnames->canonical;

        if ($nginxConfig !== null) {
            $this->newLine();
            info('=== Generated nginx config ===');
            $this->line($nginxConfig);
        }

        $this->newLine();
        info('=== Dry-run summary ===');
        info('The following steps would be executed:');
        info('1. Server: upload nginx config to '.Vm06NginxConfig::remoteUploadPath($newDomain));
        info('   Server: '.$this->changeDomainCommand($oldDomain, $hostnames));
        info("   - Directory: {$oldPath} → {$newPath}");
        info('   - Nginx, PHP-FPM, SSL, cron will be updated');
        info("   - Server .env: APP_URL=https://{$newDomain}, then the caches of the live release are rebuilt");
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

    private function changeDomainCommand(string $oldDomain, Vm06Hostnames $hostnames): string
    {
        return implode(' ', array_map('escapeshellarg', [
            ...['sudo', 'sh', '/home/nettt/change-domain.sh'],
            $oldDomain,
            $hostnames->canonical,
            Vm06NginxConfig::remoteUploadPath($hostnames->canonical),
            ...$hostnames->certificateNames(),
        ]));
    }

    private function changeDomainOnServer(RemoteConnection $remote, string $oldDomain, Vm06Hostnames $hostnames, ?string $nginxConfig): bool
    {
        $newDomain = $hostnames->canonical;

        if ($this->state->isCompleted(Vm06SiteState::STEP_DOMAIN_CHANGED_ON_SERVER)) {
            $this->line('✓ Domain already changed on server (resume)');

            return true;
        }

        if ($nginxConfig === null) {
            error('No nginx config available to install.');

            return false;
        }

        info('Uploading new nginx config...');
        $upload = $remote->uploadContents($nginxConfig, Vm06NginxConfig::remoteUploadPath($newDomain));

        if (! $upload->successful()) {
            error('Failed to upload the nginx config: '.trim($upload->errorOutput()));

            return false;
        }

        info("Changing domain on vm06: {$oldDomain} → {$newDomain}...");

        $result = $remote->executeLongRunningRemoteCommand($this->changeDomainCommand($oldDomain, $hostnames));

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

    /**
     * The live release keeps caches with absolute paths below the old site directory (compiled config, the
     * per-release Stache, the static cache) and APP_URL still points at the old domain, so the site errors until
     * the next deploy. Fix both in place, so the go-live never depends on Envoyer or a successful deploy.
     */
    private function refreshServerApplication(RemoteConnection $remote, string $newDomain, string $newPath): bool
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_SERVER_APPLICATION_REFRESHED)) {
            $this->line('✓ Application already refreshed on server (resume)');

            return true;
        }

        info('Pointing APP_URL to the new domain and rebuilding the caches of the live release...');

        $result = $remote->executeLongRunningRemoteCommand(self::refreshServerApplicationCommand($newDomain, $newPath));

        if (! $result->successful()) {
            error("Failed to refresh the application (exit code {$result->exitCode()}):");
            $this->line(trim($result->errorOutput()) ?: trim($result->output()));

            return false;
        }

        $this->state->markCompleted(Vm06SiteState::STEP_SERVER_APPLICATION_REFRESHED);
        $this->line('✓ APP_URL updated and caches rebuilt on server');

        return true;
    }

    public static function refreshServerApplicationCommand(string $newDomain, string $newPath): string
    {
        $setEnv = sprintf(
            'if [ -f .env ]; then sed -i -e %s -e %s .env; fi',
            escapeshellarg("s#^APP_URL=.*#APP_URL=https://{$newDomain}#"),
            escapeshellarg("s#^REMOTE_SITE_FOLDER=.*#REMOTE_SITE_FOLDER={$newDomain}#"),
        );

        return implode(' && ', [
            'cd '.escapeshellarg($newPath),
            $setEnv,
            'cd current',
            'rm -rf '.ReleaseStacheCache::RELATIVE_PATH,
            'php artisan optimize:clear',
            'php artisan optimize',
            'if [ -f please ]; then php please stache:warm || exit 1; php please static:clear; php please static:warm || true; fi',
        ]);
    }

    private function updateEnvoyer(EnvoyerService $envoyer, array $project, array $server, string $newDomain, string $newPath): void
    {
        if (! $this->state->isCompleted(Vm06SiteState::STEP_ENVOYER_PATH_UPDATED)) {
            try {
                info('Updating deployment path...');
                $envoyer->updateServerDeploymentPath((int) $project['id'], (int) $server['id'], $newPath);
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
            $envoyer->updateProjectMonitor((int) $project['id'], "https://{$newDomain}");
            $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_MONITOR_UPDATED);
            $this->line("  ✓ Monitor URL: https://{$newDomain}");
        } catch (EnvoyerApiException $e) {
            warning('Envoyer monitor update failed: '.$e->getMessage());
            warning('Update the monitor URL manually in Envoyer.');
        }
    }

    /**
     * False only when the write was not approved: then the run stops, so a re-run
     * asks again. A failure in Envoyer is a warning, as with the other steps.
     */
    private function updateEnvoyerEnvironment(EnvoyerService $envoyer, array $project, array $server, string $newDomain): bool
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_ENVOYER_ENV_UPDATED)) {
            $this->line('  ✓ Envoyer environment already updated (resume)');

            return true;
        }

        $encryptionKey = (string) ($this->option('envoyer-key') ?? text(
            label: 'Envoyer environment encryption key',
            default: 'test',
            required: true,
        ));

        $canAsk = ! $this->option('force') && EnvironmentApproval::canAsk($this->input->isInteractive());

        try {
            $result = $envoyer->setEnvironmentValues(
                (int) $project['id'],
                $encryptionKey,
                ['APP_URL' => "https://{$newDomain}", 'REMOTE_SITE_FOLDER' => $newDomain],
                [(int) $server['id']],
                (new EnvironmentApproval($this, $canAsk))(...),
            );
        } catch (EnvoyerApiException $e) {
            warning('Failed to update Envoyer environment: '.$e->getMessage());
            warning("Update APP_URL and REMOTE_SITE_FOLDER manually in Envoyer for {$newDomain}.");

            return true;
        }

        if ($result === EnvironmentWriteResult::Declined) {
            warning("The environment in Envoyer was not changed. APP_URL and REMOTE_SITE_FOLDER still have to be set for {$newDomain}.");

            return false;
        }

        if ($result === EnvironmentWriteResult::NoEnvironment) {
            warning('Envoyer environment is empty — nothing to update.');

            return true;
        }

        $this->state->markCompleted(Vm06SiteState::STEP_ENVOYER_ENV_UPDATED);

        if ($result === EnvironmentWriteResult::Unchanged) {
            $this->line('  ✓ APP_URL and REMOTE_SITE_FOLDER already match the new domain');

            return true;
        }

        $this->line("  ✓ APP_URL set to https://{$newDomain}");
        $this->line("  ✓ REMOTE_SITE_FOLDER set to {$newDomain}");

        return true;
    }

    private function triggerDeploy(EnvoyerService $envoyer, array $project): void
    {
        if ($this->state->isCompleted(Vm06SiteState::STEP_REMOTE_DEPLOY_TRIGGERED)) {
            $this->line('  ✓ Deploy already triggered (resume)');

            return;
        }

        try {
            info('Triggering deploy in Envoyer...');
            $deployment = $envoyer->deploy((int) $project['id'], (string) ($project['branch'] ?? 'main'));
            $this->state->markCompleted(Vm06SiteState::STEP_REMOTE_DEPLOY_TRIGGERED);
            if (isset($deployment['id'])) {
                $this->line("  ✓ Deployment started (ID: {$deployment['id']})");
            } else {
                $this->line('  ✓ Deployment started');
            }
            info("Watch progress at: https://envoyer.io/projects/{$project['id']}");
        } catch (EnvoyerApiException $e) {
            warning('Failed to trigger deploy: '.$e->getMessage());
            warning('Check the deployments in Envoyer, and start one there if none is running, to apply the new domain settings.');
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

            if (EnvFile::has($content, $key)) {
                File::put($path, EnvFile::set($content, $key, $newValue));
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
