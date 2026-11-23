<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;

beforeEach(function () {
    $this->originalBasePath = base_path();
    $this->basePath = sys_get_temp_dir().'/nettt-tools-sync-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->basePath.'/public/assets');
    $this->app->setBasePath($this->basePath);
});

afterEach(function () {
    $this->app->setBasePath($this->originalBasePath);
    File::deleteDirectory($this->basePath);
});

it('checks the shared layout again after it was missing, so a push after the first deployment lands in shared', function () {
    $rsyncTargets = [];

    Process::fake([
        'rsync *' => function (PendingProcess $process) use (&$rsyncTargets) {
            preg_match('/\S+$/', (string) $process->command, $target);
            $rsyncTargets[] = $target[0];

            return Process::result();
        },
        '*test -d*/shared*' => Process::sequence()
            ->push(Process::result(exitCode: 1))
            ->push(Process::result()),
        '*' => Process::result(),
    ]);

    $strategy = app(SyncStrategy::class);

    expect($strategy->pushAssets(ProjectType::Statamic))->toBe(0)
        ->and($strategy->pushAssets(ProjectType::Statamic))->toBe(0)
        ->and($rsyncTargets)->toBe([
            'testuser@test.example.com:/srv/www/sites/test-site/public/assets/',
            'testuser@test.example.com:/srv/www/sites/test-site/shared/public/assets/',
        ]);
});

it('remembers an existing shared layout', function () {
    Process::fake();

    $strategy = app(SyncStrategy::class);
    $strategy->pushAssets(ProjectType::Statamic);
    $strategy->pushAssets(ProjectType::Statamic);

    Process::assertRanTimes(fn (PendingProcess $process) => str_contains((string) $process->command, 'test -d'), 1);
});
