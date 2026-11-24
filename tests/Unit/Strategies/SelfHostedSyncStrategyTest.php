<?php

declare(strict_types=1);

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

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

function localDumpPathFrom(PendingProcess $process): string
{
    preg_match("/> '([^']+)'$/", (string) $process->command, $matches);

    return $matches[1];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function databasePullFakes(?string &$dumpPath, array $overrides = []): array
{
    return $overrides + [
        '*gzip -1*' => function (PendingProcess $process) use (&$dumpPath) {
            $dumpPath = localDumpPathFrom($process);
            file_put_contents($dumpPath, 'compressed dump');

            return Process::result();
        },
        'gzip -t *' => Process::result(),
        '*gzip -dc*| tail*' => Process::result("-- Dump completed on 2026-11-24 10:00:00\n"),
        '*' => Process::result(),
    ];
}

function timeoutException(): ProcessTimedOutException
{
    $process = new SymfonyProcess(['mysql']);

    return new ProcessTimedOutException(
        new SymfonyProcessTimedOutException($process, SymfonyProcessTimedOutException::TYPE_GENERAL),
        new ProcessResult($process),
    );
}

it('streams the database dump compressed into a local file without writing it on the server', function () {
    $dumpPath = null;
    Process::fake(databasePullFakes($dumpPath));

    expect(app(SyncStrategy::class)->pullDatabase())->toBe(0)
        ->and($dumpPath)->not->toBeNull()
        ->and(file_exists($dumpPath))->toBeFalse();

    Process::assertRan(fn (PendingProcess $process) => str_starts_with((string) $process->command, 'ssh ')
        && str_contains((string) $process->command, 'sudo mysqldump')
        && str_contains((string) $process->command, '| gzip -1')
        && preg_match("/mysqldump[^']*>/", (string) $process->command) === 0);
    Process::assertRan(fn (PendingProcess $process) => str_contains((string) $process->command, '| mysql ')
        && $process->timeout === null);
    Process::assertNotRan(fn (PendingProcess $process) => str_starts_with((string) $process->command, 'scp '));
});

it('removes the local dump and does not import when the download fails', function () {
    $dumpPath = null;
    Process::fake(databasePullFakes($dumpPath, [
        '*gzip -1*' => function (PendingProcess $process) use (&$dumpPath) {
            $dumpPath = localDumpPathFrom($process);
            file_put_contents($dumpPath, 'partial');

            return Process::result(errorOutput: 'Connection reset by peer', exitCode: 255);
        },
    ]));

    expect(app(SyncStrategy::class)->pullDatabase())->toBe(1)
        ->and(file_exists($dumpPath))->toBeFalse();

    Process::assertNotRan(fn (PendingProcess $process) => str_contains((string) $process->command, '| mysql '));
});

it('removes the local dump when the download throws', function () {
    $dumpPath = null;
    Process::fake(databasePullFakes($dumpPath, [
        '*gzip -1*' => function (PendingProcess $process) use (&$dumpPath) {
            $dumpPath = localDumpPathFrom($process);
            file_put_contents($dumpPath, 'partial');

            throw new RuntimeException('ssh crashed');
        },
    ]));

    expect(app(SyncStrategy::class)->pullDatabase())->toBe(1)
        ->and(file_exists($dumpPath))->toBeFalse();
});

it('removes the local dump when the import times out', function () {
    $dumpPath = null;
    Process::fake(databasePullFakes($dumpPath, [
        '*| mysql *' => fn () => throw timeoutException(),
    ]));

    expect(app(SyncStrategy::class)->pullDatabase())->toBe(1)
        ->and(file_exists($dumpPath))->toBeFalse();
});

it('refuses to import a partial dump', function () {
    $dumpPath = null;
    Process::fake(databasePullFakes($dumpPath, [
        'gzip -t *' => Process::result(errorOutput: 'gzip: unexpected end of file', exitCode: 1),
    ]));

    expect(app(SyncStrategy::class)->pullDatabase())->toBe(1)
        ->and(file_exists($dumpPath))->toBeFalse();

    Process::assertNotRan(fn (PendingProcess $process) => str_contains((string) $process->command, '| mysql '));
});

it('refuses to import a dump without the mysqldump completion marker', function () {
    $dumpPath = null;
    Process::fake(databasePullFakes($dumpPath, [
        '*gzip -dc*| tail*' => Process::result("INSERT INTO `orders` VALUES (1);\n"),
    ]));

    expect(app(SyncStrategy::class)->pullDatabase())->toBe(1);

    Process::assertNotRan(fn (PendingProcess $process) => str_contains((string) $process->command, '| mysql '));
});

it('removes the local dump when the pull is interrupted with Ctrl-C', function () {
    $dumpPath = null;
    Process::fake(databasePullFakes($dumpPath, [
        '*gzip -1*' => function (PendingProcess $process) use (&$dumpPath) {
            $dumpPath = localDumpPathFrom($process);
            file_put_contents($dumpPath, 'partial');
            posix_kill(getmypid(), SIGINT);

            return Process::result();
        },
    ]));

    expect(app(SyncStrategy::class)->pullDatabase())->toBe(1)
        ->and(file_exists($dumpPath))->toBeFalse();

    Process::assertNotRan(fn (PendingProcess $process) => str_contains((string) $process->command, '| mysql '));
})->skip(! function_exists('pcntl_signal'), 'Requires the pcntl extension.');

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function databasePushFakes(array $overrides = []): array
{
    return $overrides + [
        'set -o pipefail; mysqldump *' => Process::result(),
        'gzip -t *' => Process::result(),
        '*gzip -dc*| tail*' => Process::result("-- Dump completed on 2026-11-24 10:00:00\n"),
        '*sha256sum*' => Process::result(hash('sha256', '').'  /tmp/test-site_push.sql.gz'),
        '*' => Process::result(),
    ];
}

function remoteDumpRemoval(): Closure
{
    return fn (PendingProcess $process) => str_contains((string) $process->command, 'rm -f')
        && str_contains((string) $process->command, '/tmp/test-site_push_');
}

it('pushes the database as a verified compressed upload and removes both dumps', function () {
    Process::fake(databasePushFakes());

    expect(app(SyncStrategy::class)->pushDatabase())->toBe(0);

    Process::assertRan(remoteDumpRemoval());

    Process::assertRan(fn (PendingProcess $process) => str_contains((string) $process->command, 'umask 077 && cat >')
        && $process->timeout === null);
    Process::assertRan(fn (PendingProcess $process) => str_contains((string) $process->command, '| sudo mysql'));
});

it('does not import on the server when the uploaded dump does not match', function () {
    Process::fake(databasePushFakes([
        '*sha256sum*' => Process::result(str_repeat('0', 64).'  /tmp/test-site_push.sql.gz'),
    ]));

    expect(app(SyncStrategy::class)->pushDatabase())->toBe(1);

    Process::assertRan(remoteDumpRemoval());

    Process::assertNotRan(fn (PendingProcess $process) => str_contains((string) $process->command, '| sudo mysql'));
});

it('removes the remote dump when the remote import times out', function () {
    Process::fake(databasePushFakes([
        '*| sudo mysql*' => fn () => throw timeoutException(),
    ]));

    expect(app(SyncStrategy::class)->pushDatabase())->toBe(1);

    Process::assertRan(remoteDumpRemoval());
});

it('never uploads a local dump that is incomplete', function () {
    Process::fake(databasePushFakes([
        'gzip -t *' => Process::result(exitCode: 1),
    ]));

    expect(app(SyncStrategy::class)->pushDatabase())->toBe(1);

    Process::assertNotRan(remoteDumpRemoval());

    Process::assertNotRan(fn (PendingProcess $process) => str_contains((string) $process->command, 'cat >'));
});
