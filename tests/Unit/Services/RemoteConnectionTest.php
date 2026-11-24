<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Nettt\NetttTools\Support\RemoteConnection;

it('builds correct ssh command', function () {
    $connection = new RemoteConnection(
        host: 'example.com',
        user: 'deploy',
        port: 22222,
        basePath: '/srv/www',
        siteFolder: 'my-site',
    );

    $command = $connection->getSshCommand();

    expect($command)->toStartWith('ssh -p 22222 ')
        ->and($command)->toEndWith(' deploy@example.com')
        ->and($command)->toContain('-o BatchMode=yes')
        ->and($command)->toContain('-o ConnectTimeout=10')
        ->and($command)->toContain('-o PreferredAuthentications=publickey')
        ->and($command)->toContain('-o StrictHostKeyChecking=accept-new');
});

it('returns site folder', function () {
    $connection = new RemoteConnection(
        host: 'example.com',
        user: 'deploy',
        port: 22,
        basePath: '/srv/www',
        siteFolder: 'my-site',
    );

    expect($connection->getSiteFolder())->toBe('my-site');
});

it('throws exception when site folder is not set', function () {
    $connection = new RemoteConnection(
        host: 'example.com',
        user: 'deploy',
        port: 22,
        basePath: '/srv/www',
        siteFolder: null,
    );

    $connection->getSiteFolder();
})->throws(RuntimeException::class, 'REMOTE_SITE_FOLDER is not set');

it('builds correct remote path', function () {
    $connection = new RemoteConnection(
        host: 'example.com',
        user: 'deploy',
        port: 22,
        basePath: '/srv/www/sites',
        siteFolder: 'my-site',
    );

    expect($connection->getRemotePath('storage/app'))->toBe('/srv/www/sites/my-site/storage/app');
});

it('builds correct shared path', function () {
    $connection = new RemoteConnection(
        host: 'example.com',
        user: 'deploy',
        port: 22,
        basePath: '/srv/www/sites',
        siteFolder: 'my-site',
    );

    expect($connection->getSharedPath('content'))->toBe('/srv/www/sites/my-site/shared/content');
});

it('has executeLongRunningRemoteCommand method', function () {
    $connection = new RemoteConnection(
        host: 'example.com',
        user: 'deploy',
        port: 22,
        basePath: '/srv/www/sites',
        siteFolder: 'my-site',
    );

    expect(method_exists($connection, 'executeLongRunningRemoteCommand'))->toBeTrue();
});

function streamingConnection(): RemoteConnection
{
    return new RemoteConnection(
        host: 'example.com',
        user: 'deploy',
        port: 22222,
        basePath: '/srv/www/sites',
        siteFolder: 'my-site',
    );
}

it('keeps a slow transfer running as long as data keeps arriving', function () {
    $localPath = tempnam(sys_get_temp_dir(), 'nettt-stream-test-');
    Process::fake(['*' => Process::describe()->runsFor(iterations: 2000)]);
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(fn () => file_put_contents($localPath, 'x', FILE_APPEND));

    try {
        $result = streamingConnection()->streamFromRemote('mysqldump | gzip -1', $localPath, idleTimeout: 60);

        expect($result->successful())->toBeTrue()
            ->and(filesize($localPath))->toBeGreaterThan(1000);
    } finally {
        @unlink($localPath);
    }

    Process::assertRan(fn (PendingProcess $process) => $process->timeout === null
        && str_ends_with((string) $process->command, sprintf("'mysqldump | gzip -1' > '%s'", $localPath)));
});

it('stops a transfer that receives no data for the idle timeout', function () {
    $localPath = tempnam(sys_get_temp_dir(), 'nettt-stream-test-');
    Process::fake(['*' => Process::describe()->runsFor(iterations: 2000)]);
    Sleep::fake(syncWithCarbon: true);

    try {
        streamingConnection()->streamFromRemote('mysqldump | gzip -1', $localPath, idleTimeout: 60);
    } finally {
        @unlink($localPath);
        Sleep::assertSleptTimes(120);
    }
})->throws(RuntimeException::class, 'The transfer stalled: no data arrived for 60 seconds.');

it('has no wall-clock timeout on uploads', function () {
    Process::fake();

    streamingConnection()->scpToRemote('/tmp/a', '/tmp/b');
    streamingConnection()->streamToRemote('/tmp/a', 'cat > /tmp/b');

    Process::assertRanTimes(fn (PendingProcess $process) => $process->timeout === null, 2);
});
