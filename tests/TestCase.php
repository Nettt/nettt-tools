<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Tests;

use Nettt\NetttTools\NetttToolsServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            NetttToolsServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('nettt-tools.remote.host', 'test.example.com');
        $app['config']->set('nettt-tools.remote.user', 'testuser');
        $app['config']->set('nettt-tools.remote.port', 22);
        $app['config']->set('nettt-tools.remote.base_path', '/srv/www/sites');
        $app['config']->set('nettt-tools.remote.site_folder', 'test-site');
    }
}
