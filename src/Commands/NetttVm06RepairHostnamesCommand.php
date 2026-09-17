<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use Nettt\NetttTools\Support\RemoteConnection;
use Nettt\NetttTools\Support\Vm06Hostnames;
use Nettt\NetttTools\Support\Vm06NginxConfig;
use RuntimeException;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\select;
use function Laravel\Prompts\warning;

final class NetttVm06RepairHostnamesCommand extends Command
{
    protected $signature = 'nettt:vm06-repair-hostnames
        {site? : Site config name in /etc/nginx/conf.d without .conf (e.g. www.bestboats.nl)}
        {--all : Check every site on vm06}
        {--alias=* : Hostname that serves the same app without redirecting (e.g. --alias=store.craithlab.com)}
        {--redirect=* : Hostname that must redirect to the canonical host (e.g. an old test domain like --redirect=mecona.n3ttt.nl)}
        {--dry-run : Show the changes without applying them}
        {--force : Apply changes without asking for confirmation per site}';

    protected $description = 'Rebuild the nginx configs on vm06 so every site redirects http → https and apex → www (subdomains never get www), keeping the application block intact.';

    private const HOST = 'vm06.nettt.nl';

    private const USER = 'nettt';

    private const PORT = 22222;

    private const SKIPPED_CONFIGS = ['00-default', 'default', 'fail2ban', 'php-fpm'];

    private const VERIFY_ATTEMPTS = 5;

    private const VERIFY_DELAY_SECONDS = 2;

    private const RESULT_COMPLIANT = 'compliant';

    private const RESULT_WOULD_CHANGE = 'would change';

    private const RESULT_CHANGED = 'changed';

    private const RESULT_SKIPPED = 'skipped';

    private const RESULT_FAILED = 'failed';

    private RemoteConnection $remote;

    public function handle(): int
    {
        $site = $this->argument('site');
        $all = (bool) $this->option('all');

        if ($site === null && ! $all || $site !== null && $all) {
            error('Pass either a site (e.g. www.bestboats.nl) or --all.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            warning('DRY-RUN MODE — no changes will be made');
            $this->newLine();
        }

        $this->remote = new RemoteConnection(
            host: self::HOST,
            user: self::USER,
            port: self::PORT,
            basePath: '/srv/www/sites',
            siteFolder: null,
        );

        if (! $this->remote->testConnection()) {
            error('Cannot establish SSH connection to '.self::HOST.'. Check your SSH key and ~/.ssh/config.');

            return self::FAILURE;
        }

        $sites = $all ? $this->listSites() : [(string) $site];
        $results = [];

        foreach ($sites as $siteName) {
            $this->newLine();
            info("=== {$siteName} ===");

            [$result, $details] = $this->repairSite($siteName, explicitSite: ! $all);
            $results[] = [$siteName, $result, $details];
        }

        $this->newLine();
        info('=== Summary ===');
        $this->table(['Site', 'Result', 'Details'], $results);

        $failed = array_filter($results, fn (array $row): bool => $row[1] === self::RESULT_FAILED);

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<string>
     */
    private function listSites(): array
    {
        $result = $this->remote->executeRemoteCommand('ls -1 /etc/nginx/conf.d/');

        if (! $result->successful()) {
            throw new RuntimeException('Could not list /etc/nginx/conf.d on vm06: '.$result->errorOutput());
        }

        $sites = [];
        foreach (explode("\n", trim($result->output())) as $file) {
            if (! str_ends_with($file, '.conf')) {
                continue;
            }

            $name = substr($file, 0, -5);

            if (! in_array($name, self::SKIPPED_CONFIGS, true)) {
                $sites[] = $name;
            }
        }

        return $sites;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function repairSite(string $site, bool $explicitSite): array
    {
        if (! preg_match('/^[a-z0-9.-]+$/', $site)) {
            error("Invalid site name: {$site}");

            return [self::RESULT_FAILED, 'invalid site name'];
        }

        $current = $this->remote->readRemoteFile("/etc/nginx/conf.d/{$site}.conf");

        if ($current === null) {
            error("/etc/nginx/conf.d/{$site}.conf not found on vm06.");

            return [self::RESULT_FAILED, 'config not found'];
        }

        try {
            $hostnames = $this->resolveHostnames($site, $current, $explicitSite);
        } catch (InvalidArgumentException|RuntimeException $e) {
            error($e->getMessage());

            return [self::RESULT_FAILED, $e->getMessage()];
        }

        if ($hostnames === null) {
            return [self::RESULT_SKIPPED, 'unknown hostnames need --alias or --redirect'];
        }

        $this->line('  Canonical: '.$hostnames->canonical);
        $this->line('  Redirects: '.($hostnames->redirectHosts === [] ? '-' : implode(', ', $hostnames->redirectHosts)));
        $this->line('  Aliases:   '.($hostnames->aliases === [] ? '-' : implode(', ', $hostnames->aliases)));

        try {
            $rebuilt = Vm06NginxConfig::rebuild($current, $hostnames);
        } catch (RuntimeException $e) {
            error('Cannot rebuild automatically: '.$e->getMessage());

            return [self::RESULT_FAILED, 'manual fix needed: '.$e->getMessage()];
        }

        if ($rebuilt === $current) {
            $this->line('  ✓ Config already compliant');

            return [self::RESULT_COMPLIANT, ''];
        }

        $missingNames = $this->namesMissingFromCertificate($rebuilt, $hostnames);

        if ($missingNames === null) {
            return [self::RESULT_FAILED, 'could not read certificate'];
        }

        if ($missingNames !== []) {
            error('The certificate does not cover: '.implode(', ', $missingNames));
            $this->line('  Add the names to /etc/dehydrated/domains.txt, run `sudo dehydrated -c`, then re-run this command.');

            return [self::RESULT_FAILED, 'certificate misses '.implode(', ', $missingNames)];
        }

        $this->line($this->diff($current, $rebuilt, $site));

        if ($this->option('dry-run')) {
            return [self::RESULT_WOULD_CHANGE, $this->describeHostnames($hostnames)];
        }

        if (! $this->option('force') && ! confirm("Apply this change to {$site}.conf?", default: false)) {
            return [self::RESULT_SKIPPED, 'not confirmed'];
        }

        $uploadPath = Vm06NginxConfig::remoteUploadPath($site);
        $upload = $this->remote->uploadContents($rebuilt, $uploadPath);

        if (! $upload->successful()) {
            error('Upload failed: '.trim($upload->errorOutput()));

            return [self::RESULT_FAILED, 'upload failed'];
        }

        $install = $this->remote->executeRemoteCommand(implode(' ', array_map('escapeshellarg', [
            'sudo', 'sh', '/home/nettt/replace-nginx-conf.sh', $site, $uploadPath,
        ])));
        $this->line(trim($install->output()));

        if (! $install->successful()) {
            error('Installing the config failed; the previous config is kept.');
            $this->line(trim($install->errorOutput()));

            return [self::RESULT_FAILED, 'nginx -t failed, rolled back'];
        }

        $problems = $this->verifyWithRetries($hostnames);

        if ($problems !== []) {
            foreach ($problems as $problem) {
                warning('  '.$problem);
            }

            return [self::RESULT_FAILED, 'applied, but verification failed: '.implode('; ', $problems)];
        }

        $this->line('  ✓ Applied and verified');

        return [self::RESULT_CHANGED, $this->describeHostnames($hostnames)];
    }

    private function resolveHostnames(string $site, string $config, bool $explicitSite): ?Vm06Hostnames
    {
        $base = Vm06Hostnames::fromInput($site);
        $aliasOption = $this->hostnameOption('alias');
        $redirectOption = $this->hostnameOption('redirect');
        $presentNames = Vm06NginxConfig::serverNames($config);

        $aliases = [];
        $redirects = [];

        foreach (array_diff($presentNames, $base->certificateNames()) as $name) {
            if (in_array($name, $aliasOption, true)) {
                $aliases[] = $name;
            } elseif (in_array($name, $redirectOption, true)) {
                $redirects[] = $name;
            } elseif ($this->input->isInteractive() && ! $this->option('force')) {
                $choice = select(
                    label: "{$site}: how should {$name} be handled?",
                    options: [
                        'alias' => 'Alias — serves the same app on its own hostname',
                        'redirect' => "Redirect — 301 to https://{$base->canonical}",
                        'skip' => 'Skip this site',
                    ],
                    default: 'redirect',
                );

                if ($choice === 'skip') {
                    return null;
                }

                if ($choice === 'alias') {
                    $aliases[] = $name;
                } else {
                    $redirects[] = $name;
                }
            } else {
                warning("  {$name} is not part of the hostname rule for {$site}. Re-run with --alias={$name} or --redirect={$name}.");

                return null;
            }
        }

        if ($explicitSite) {
            $aliases = array_merge($aliases, array_diff($aliasOption, $presentNames));
            $redirects = array_merge($redirects, array_diff($redirectOption, $presentNames, $base->certificateNames()));
        }

        return Vm06Hostnames::fromInput($site, $aliases, $redirects);
    }

    /**
     * @return list<string>
     */
    private function hostnameOption(string $name): array
    {
        $hostnames = [];
        foreach ((array) $this->option($name) as $value) {
            foreach (explode(',', (string) $value) as $hostname) {
                if (trim($hostname) !== '') {
                    $hostnames[] = Vm06Hostnames::normalize($hostname);
                }
            }
        }

        return $hostnames;
    }

    /**
     * @return list<string>|null
     */
    private function namesMissingFromCertificate(string $config, Vm06Hostnames $hostnames): ?array
    {
        $directory = Vm06NginxConfig::applicationBlock($config)->certificateDirectory();

        $result = $this->remote->executeRemoteCommand(sprintf(
            'sudo openssl x509 -noout -ext subjectAltName -in %s',
            escapeshellarg("/etc/dehydrated/certs/{$directory}/fullchain.pem"),
        ));

        if (! $result->successful()) {
            error("Could not read the certificate in /etc/dehydrated/certs/{$directory}/: ".trim($result->errorOutput()));

            return null;
        }

        preg_match_all('/DNS:([^,\s]+)/', $result->output(), $matches);
        $covered = array_map('strtolower', $matches[1]);

        return array_values(array_diff($hostnames->certificateNames(), $covered));
    }

    private function diff(string $current, string $rebuilt, string $site): string
    {
        $directory = sys_get_temp_dir().'/nettt-vm06-diff-'.bin2hex(random_bytes(4));
        mkdir($directory);

        try {
            file_put_contents("{$directory}/current", $current);
            file_put_contents("{$directory}/new", $rebuilt);

            $result = Process::run([
                'diff', '-u',
                '--label', "{$site}.conf (current)",
                '--label', "{$site}.conf (new)",
                "{$directory}/current", "{$directory}/new",
            ]);

            return rtrim($result->output());
        } finally {
            @unlink("{$directory}/current");
            @unlink("{$directory}/new");
            @rmdir($directory);
        }
    }

    /**
     * nginx reloads gracefully: for a moment the old workers still answer with
     * the previous config. Give the reload time and retry before reporting.
     *
     * @return list<string>
     */
    private function verifyWithRetries(Vm06Hostnames $hostnames): array
    {
        $problems = [];

        for ($attempt = 1; $attempt <= self::VERIFY_ATTEMPTS; $attempt++) {
            Sleep::for(self::VERIFY_DELAY_SECONDS)->seconds();

            $problems = $this->verify($hostnames, reportSuccess: $attempt === self::VERIFY_ATTEMPTS);

            if ($problems === []) {
                $this->line(sprintf('  ✓ All %d hostname checks passed', count($hostnames->certificateNames()) * 2));

                return [];
            }
        }

        return $problems;
    }

    /**
     * Request every hostname over http and https without following redirects
     * and check it ends up on the right https host in exactly one hop.
     *
     * @return list<string>
     */
    private function verify(Vm06Hostnames $hostnames, bool $reportSuccess): array
    {
        $expectations = [
            "http://{$hostnames->canonical}/" => "https://{$hostnames->canonical}/",
            "https://{$hostnames->canonical}/" => null,
        ];

        foreach ($hostnames->redirectHosts as $host) {
            $expectations["http://{$host}/"] = "https://{$hostnames->canonical}/";
            $expectations["https://{$host}/"] = "https://{$hostnames->canonical}/";
        }

        foreach ($hostnames->aliases as $host) {
            $expectations["http://{$host}/"] = "https://{$host}/";
            $expectations["https://{$host}/"] = null;
        }

        $problems = [];

        foreach ($expectations as $url => $expectedLocation) {
            try {
                $response = Http::withoutRedirecting()->timeout(15)->get($url);
            } catch (ConnectionException $e) {
                $problems[] = "{$url} is not reachable: {$e->getMessage()}";

                continue;
            }

            $location = $response->header('Location');

            if ($expectedLocation !== null) {
                if ($response->status() !== 301 || $location !== $expectedLocation) {
                    $problems[] = "{$url} returned {$response->status()} → '{$location}', expected 301 → {$expectedLocation}";

                    continue;
                }

                if ($reportSuccess) {
                    $this->line("  ✓ {$url} → 301 {$location}");
                }

                continue;
            }

            $host = (string) parse_url($url, PHP_URL_HOST);
            $redirectsElsewhere = $response->redirect()
                && $location !== ''
                && str_starts_with($location, 'http')
                && ! str_starts_with($location, "https://{$host}/");

            if ($response->serverError() || $redirectsElsewhere) {
                $problems[] = "{$url} returned {$response->status()}".($location !== '' ? " → {$location}" : '');

                continue;
            }

            if ($reportSuccess) {
                $this->line("  ✓ {$url} → {$response->status()}".($location !== '' ? " {$location}" : ''));
            }
        }

        return $problems;
    }

    private function describeHostnames(Vm06Hostnames $hostnames): string
    {
        $parts = ["canonical {$hostnames->canonical}"];

        if ($hostnames->redirectHosts !== []) {
            $parts[] = 'redirects '.implode(', ', $hostnames->redirectHosts);
        }

        if ($hostnames->aliases !== []) {
            $parts[] = 'aliases '.implode(', ', $hostnames->aliases);
        }

        return implode('; ', $parts);
    }
}
