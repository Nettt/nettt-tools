<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Laravel\Prompts\Prompt;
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
