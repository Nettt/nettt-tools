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
