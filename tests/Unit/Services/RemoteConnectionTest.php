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

    expect($connection->getSshCommand())->toBe('ssh -p 22222 deploy@example.com');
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

