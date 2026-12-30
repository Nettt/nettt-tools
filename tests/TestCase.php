<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Tests;

use Nettt\NetttTools\NetttToolsServiceProvider;
use Nettt\NetttTools\Support\McpKey;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * Tests must never see the real personal key of whoever runs them.
     */
    protected function setUp(): void
    {
        putenv(McpKey::ENVIRONMENT_VARIABLE);

        parent::setUp();

        $this->app->singleton(McpKey::class, fn () => new McpKey('nettt-tools-tests-no-such-item'));
    }

    protected function tearDown(): void
    {
        putenv(McpKey::ENVIRONMENT_VARIABLE);

        parent::tearDown();
    }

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
