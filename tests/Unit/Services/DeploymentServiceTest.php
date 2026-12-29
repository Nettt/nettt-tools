<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Laravel\Prompts\Prompt;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Services\DeploymentService;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

function runDeploymentNpmBuild(DeploymentService $service): bool
{
    $method = new ReflectionMethod($service, 'runNpmBuild');
    $method->setAccessible(true);

    return $method->invoke($service);
}

function deploymentServiceForRelease(string $releasePath): DeploymentService
{
    $service = new DeploymentService;
    (new ReflectionProperty($service, 'releasePath'))->setValue($service, $releasePath);

    return $service;
}

function makeReleaseDirectory(bool $withLockfile): string
{
    $releasePath = sys_get_temp_dir().'/nettt-tools-release-'.bin2hex(random_bytes(6));
    mkdir($releasePath);

    if ($withLockfile) {
        file_put_contents($releasePath.'/package-lock.json', '{}');
    }

    return $releasePath;
}

function removeReleaseDirectory(string $releasePath): void
{
    if (is_file($releasePath.'/package-lock.json')) {
        unlink($releasePath.'/package-lock.json');
    }

    rmdir($releasePath);
}

it('runs npm ci when the release contains a package-lock.json', function (): void {
    config()->set('nettt-tools.deployment.npm_install_timeout', 1_200);
    $releasePath = makeReleaseDirectory(withLockfile: true);

    Prompt::fake();
    Process::fake();

    try {
        expect(runDeploymentNpmBuild(deploymentServiceForRelease($releasePath)))->toBeTrue();
    } finally {
        removeReleaseDirectory($releasePath);
    }

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'npm ci'
        && $process->path === $releasePath
        && $process->timeout === 1_200);
    Process::assertDidntRun('npm install');
    Process::assertRan('npm run build');
});

it('keeps npm install when the release has no package-lock.json', function (): void {
    $releasePath = makeReleaseDirectory(withLockfile: false);

    Prompt::fake();
    Process::fake();

    try {
        expect(runDeploymentNpmBuild(deploymentServiceForRelease($releasePath)))->toBeTrue();
    } finally {
        removeReleaseDirectory($releasePath);
    }

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'npm install'
        && $process->path === $releasePath);
    Process::assertDidntRun('npm ci');
});

it('stops before chmod and build when npm ci fails', function (): void {
    $releasePath = makeReleaseDirectory(withLockfile: true);

    Prompt::fake();
    Process::preventStrayProcesses();
    Process::fake([
        'npm ci' => Process::result(errorOutput: 'package-lock.json is out of sync', exitCode: 1),
    ]);

    try {
        expect(runDeploymentNpmBuild(deploymentServiceForRelease($releasePath)))->toBeFalse();
    } finally {
        removeReleaseDirectory($releasePath);
    }

    Process::assertRan('npm ci');
    Process::assertDidntRun('chmod +x node_modules/.bin/*');
    Process::assertDidntRun('npm run build');
});

it('uses separately configured timeouts for npm install and build', function (): void {
    config()->set('nettt-tools.deployment.npm_install_timeout', 1_200);
    config()->set('nettt-tools.deployment.npm_build_timeout', 1_800);

    Prompt::fake();
    Process::fake();

    expect(runDeploymentNpmBuild(new DeploymentService))->toBeTrue();

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'npm install'
        && $process->timeout === 1_200);
    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'npm run build'
        && $process->timeout === 1_800);
});

it('falls back to safe npm timeouts for invalid configuration', function (): void {
    config()->set('nettt-tools.deployment.npm_install_timeout', 0);
    config()->set('nettt-tools.deployment.npm_build_timeout', -1);

    Prompt::fake();
    Process::fake();

    expect(runDeploymentNpmBuild(new DeploymentService))->toBeTrue();

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'npm install'
        && $process->timeout === 900);
    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'npm run build'
        && $process->timeout === 900);
});

it('stops before chmod and build when npm install fails', function (): void {
    Prompt::fake();
    Process::preventStrayProcesses();
    Process::fake([
        'npm install' => Process::result(errorOutput: 'Registry unavailable', exitCode: 1),
    ]);

    expect(runDeploymentNpmBuild(new DeploymentService))->toBeFalse();

    Process::assertRan('npm install');
    Process::assertDidntRun('chmod +x node_modules/.bin/*');
    Process::assertDidntRun('npm run build');
});

it('stops cleanly when npm install times out', function (): void {
    Prompt::fake();
    Process::preventStrayProcesses();
    Process::fake([
        'npm install' => new SymfonyProcessTimedOutException(
            new SymfonyProcess(['npm', 'install'], timeout: 900),
            SymfonyProcessTimedOutException::TYPE_GENERAL,
        ),
    ]);

    expect(runDeploymentNpmBuild(new DeploymentService))->toBeFalse();

    Process::assertDidntRun('chmod +x node_modules/.bin/*');
    Process::assertDidntRun('npm run build');
});

function runDeploymentTests(DeploymentService $service): void
{
    $method = new ReflectionMethod($service, 'runTests');
    $method->setAccessible(true);
    $method->invoke($service);
}

it('runs the deployment tests with the configured timeout', function (): void {
    config()->set('nettt-tools.deployment.tests_timeout', 1_500);

    Prompt::fake();
    Process::fake();

    runDeploymentTests(new DeploymentService);

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'php artisan test --group=deploy --stop-on-failure'
        && $process->timeout === 1_500);
});

it('falls back to a safe timeout for the deployment tests', function (): void {
    config()->set('nettt-tools.deployment.tests_timeout', 0);

    Prompt::fake();
    Process::fake();

    runDeploymentTests(new DeploymentService);

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'php artisan test --group=deploy --stop-on-failure'
        && $process->timeout === 900);
});

it('keeps deploying when the deployment tests time out', function (): void {
    Prompt::fake();
    Process::preventStrayProcesses();
    Process::fake([
        'php artisan test --group=deploy --stop-on-failure' => new SymfonyProcessTimedOutException(
            new SymfonyProcess(['php', 'artisan', 'test'], timeout: 900),
            SymfonyProcessTimedOutException::TYPE_GENERAL,
        ),
    ]);

    expect(fn () => runDeploymentTests(new DeploymentService))->not->toThrow(Throwable::class);
});

function rebuildDeploymentCaches(DeploymentService $service, ProjectType $type): bool
{
    $method = new ReflectionMethod($service, 'rebuildApplicationCaches');

    return $method->invoke($service, $type);
}

it('runs artisan commands with the configured timeout instead of the 60 second process default', function (): void {
    config()->set('nettt-tools.deployment.artisan_timeout', 1_800);

    Prompt::fake();
    Process::fake();

    rebuildDeploymentCaches(new DeploymentService, ProjectType::Statamic);

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === 'php please stache:warm'
        && $process->timeout === 1_800);
});

/**
 * @param  list<string>  $commands
 */
function recordCacheCommands(array &$commands, ?string $failingCommand = null): void
{
    Prompt::fake();
    Process::fake(function (PendingProcess $process) use (&$commands, $failingCommand) {
        if (preg_match('/^php (please|artisan optimize)/', (string) $process->command) === 1) {
            $commands[] = $process->command;
        }

        return Process::result(exitCode: $process->command === $failingCommand ? 1 : 0);
    });
}

it('clears the stache of a Statamic release before it rebuilds the application caches and warms it again', function (): void {
    $commands = [];
    recordCacheCommands($commands);

    expect(rebuildDeploymentCaches(new DeploymentService, ProjectType::Statamic))->toBeTrue()
        ->and($commands)->toBe([
            'php please stache:clear',
            'php artisan optimize:clear',
            'php artisan optimize',
            'php please stache:warm',
        ]);
});

it('only rebuilds the application caches of a Laravel release', function (): void {
    $commands = [];
    recordCacheCommands($commands);

    expect(rebuildDeploymentCaches(new DeploymentService, ProjectType::Laravel))->toBeTrue()
        ->and($commands)->toBe(['php artisan optimize:clear', 'php artisan optimize']);
});

it('stops the deploy at the first cache command that fails', function (string $deployMethod, string $failingCommand, array $expectedCommands): void {
    [$service, $siteDirectory] = deploymentServiceForSite(withPassportKeys: false);
    $commands = [];
    recordCacheCommands($commands, $failingCommand);

    try {
        expect((new ReflectionMethod($service, $deployMethod))->invoke($service))->toBe(1);
    } finally {
        File::deleteDirectory($siteDirectory);
    }

    expect($commands)->toBe($expectedCommands);
})->with([
    'Statamic, stache:clear' => ['deployStatamic', 'php please stache:clear', ['php please stache:clear']],
    'Statamic, optimize:clear' => ['deployStatamic', 'php artisan optimize:clear', ['php please stache:clear', 'php artisan optimize:clear']],
    'Statamic, optimize' => ['deployStatamic', 'php artisan optimize', ['php please stache:clear', 'php artisan optimize:clear', 'php artisan optimize']],
    'Statamic, stache:warm' => ['deployStatamic', 'php please stache:warm', ['php please stache:clear', 'php artisan optimize:clear', 'php artisan optimize', 'php please stache:warm']],
    'Laravel, optimize:clear' => ['deployLaravel', 'php artisan optimize:clear', ['php artisan optimize:clear']],
]);

it('rebuilds the caches in the deploy hook, before Envoyer activates the release', function (string $deployMethod): void {
    $siteDirectory = sys_get_temp_dir().'/nettt-tools-site-'.bin2hex(random_bytes(6));
    $releasePath = $siteDirectory.'/releases/20261022120000';
    mkdir($releasePath.'/public', recursive: true);
    mkdir($siteDirectory.'/shared');
    $service = deploymentServiceForRelease($releasePath);
    (new ReflectionProperty($service, 'baseDir'))->setValue($service, $siteDirectory);
    (new ReflectionProperty($service, 'sharedDir'))->setValue($service, $siteDirectory.'/shared');

    Prompt::fake();
    Process::fake();

    try {
        expect((new ReflectionMethod($service, $deployMethod))->invoke($service))->toBe(0);
    } finally {
        File::deleteDirectory($siteDirectory);
    }

    Process::assertRan('php artisan optimize');
})->with(['deployStatamic', 'deployLaravel']);

it('leaves the caches of a release in place when the deploy hook already built them', function (): void {
    $releasePath = sys_get_temp_dir().'/nettt-tools-release-'.bin2hex(random_bytes(6));
    mkdir($releasePath.'/bootstrap/cache', recursive: true);
    $service = deploymentServiceForRelease($releasePath);
    $cachesWereBuilt = new ReflectionMethod($service, 'cachesWereBuiltBeforeActivation');

    try {
        expect($cachesWereBuilt->invoke($service))->toBeFalse();

        file_put_contents($releasePath.'/bootstrap/cache/config.php', '<?php return [];');

        expect($cachesWereBuilt->invoke($service))->toBeTrue();
    } finally {
        @unlink($releasePath.'/bootstrap/cache/config.php');
        rmdir($releasePath.'/bootstrap/cache');
        rmdir($releasePath.'/bootstrap');
        rmdir($releasePath);
    }
});

/**
 * @return array{0: DeploymentService, 1: string, 2: string}
 */
function deploymentServiceForSite(bool $withPassportKeys): array
{
    $siteDirectory = sys_get_temp_dir().'/nettt-tools-site-'.bin2hex(random_bytes(6));
    $releasePath = $siteDirectory.'/releases/20261118165100';
    mkdir($releasePath.'/public', recursive: true);
    mkdir($siteDirectory.'/shared');
    mkdir($siteDirectory.'/storage');

    if ($withPassportKeys) {
        file_put_contents($siteDirectory.'/storage/oauth-private.key', 'private');
        file_put_contents($siteDirectory.'/storage/oauth-public.key', 'public');
    }

    $service = deploymentServiceForRelease($releasePath);
    (new ReflectionProperty($service, 'baseDir'))->setValue($service, $siteDirectory);
    (new ReflectionProperty($service, 'sharedDir'))->setValue($service, $siteDirectory.'/shared');

    return [$service, $siteDirectory, $releasePath];
}

it('sets files to 664 but keeps key files under storage at 600', function (): void {
    $commands = [];

    Prompt::fake();
    Process::fake(function (PendingProcess $process) use (&$commands) {
        $commands[] = $process->command;

        return Process::result();
    });

    $service = new DeploymentService;
    (new ReflectionMethod($service, 'setPermissions'))->invoke($service, '/srv/www/sites/mcp.n3ttt.nl/storage', 'Setting permissions...');

    expect(array_values(array_filter($commands, fn (string $command): bool => str_starts_with($command, 'find '))))->toBe([
        "find '/srv/www/sites/mcp.n3ttt.nl/storage' -type d -exec chmod 775 {} +",
        "find '/srv/www/sites/mcp.n3ttt.nl/storage' -type f ! -path '*/storage/*.key' -exec chmod 664 {} +",
        "find '/srv/www/sites/mcp.n3ttt.nl/storage' -type f -path '*/storage/*.key' -exec chmod 600 {} +",
    ]);
});

it('keeps key files under storage at 600 or 660 and never world-readable through a deploy', function (string $deployMethod, bool $withPassportKeys): void {
    [$service, $siteDirectory, $releasePath] = deploymentServiceForSite($withPassportKeys);
    $commands = [];

    Prompt::fake();
    Process::fake(function (PendingProcess $process) use (&$commands) {
        $commands[] = $process->command;

        return Process::result();
    });

    try {
        expect((new ReflectionMethod($service, $deployMethod))->invoke($service))->toBe(0);
    } finally {
        File::deleteDirectory($siteDirectory);
    }

    $fileModeCommands = array_values(array_filter(
        $commands,
        fn (string $command): bool => str_contains($command, '-type f') || str_starts_with($command, 'chmod -R'),
    ));

    expect($fileModeCommands)->not->toBeEmpty();

    foreach ($fileModeCommands as $command) {
        if (str_contains($command, 'chmod 664')) {
            expect($command)->toContain("! -path '*/storage/*.key'");
        }

        expect($command)->not->toMatch('/chmod (-R )?\S*o[+=]/');
    }

    foreach ([$siteDirectory.'/storage', $releasePath] as $path) {
        $lastKeyCommand = sprintf("find '%s' -type f -path '*/storage/*.key' -exec chmod 600 {} +", $path);

        expect($commands)->toContain($lastKeyCommand)
            ->and(array_search($lastKeyCommand, $commands, true))
            ->toBeGreaterThan(array_search(sprintf("find '%s' -type f ! -path '*/storage/*.key' -exec chmod 664 {} +", $path), $commands, true));
    }
})->with(['deployLaravel', 'deployStatamic'])->with(['with Passport keys' => true, 'without Passport keys' => false]);

it('warns about development SMTP without stopping a production deploy', function (
    string $mailer,
    array $smtp,
    bool $expectsWarning,
): void {
    [$service, $siteDirectory, $releasePath] = deploymentServiceForSite(withPassportKeys: false);
    symlink($releasePath, $siteDirectory.'/current');

    app()->instance('env', 'production');
    config()->set('mail.default', $mailer);
    config()->set('mail.mailers.smtp', ['transport' => 'smtp', ...$smtp]);
    config()->set('mail.mailers.sendmail', ['transport' => 'sendmail']);
    Prompt::fake();
    Process::fake();

    try {
        expect($service->run(ProjectType::Laravel))->toBe(0);
    } finally {
        File::deleteDirectory($siteDirectory);
    }

    $warning = 'De mailinstelling verwijst naar een lokale SMTP-server of mailvanger';

    if ($expectsWarning) {
        Prompt::assertOutputContains($warning);
    } else {
        Prompt::assertOutputDoesntContain($warning);
    }

    Prompt::assertOutputDoesntContain('example-secret');
    Process::assertRan('php artisan migrate --force');
})->with([
    'copied development defaults' => ['smtp', ['host' => '127.0.0.1', 'port' => 2525], true],
    'IPv6 loopback' => ['smtp', ['host' => '[::1]', 'port' => 1025], true],
    'named mail catcher' => ['smtp', ['host' => 'Mailpit.', 'port' => 25], true],
    'host overridden by an SMTP URL' => ['smtp', ['host' => 'smtp.example.com', 'port' => 587, 'url' => 'smtp://test:example-secret@localhost:2525'], true],
    'external SMTP' => ['smtp', ['host' => 'smtp.example.com', 'port' => 2525], false],
    'local Postfix relay' => ['smtp', ['host' => 'localhost', 'port' => 25], false],
    'sendmail with unused development values' => ['sendmail', ['host' => '127.0.0.1', 'port' => 2525], false],
]);
