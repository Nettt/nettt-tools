<?php

declare(strict_types=1);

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
