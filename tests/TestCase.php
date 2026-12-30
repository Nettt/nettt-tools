<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Tests;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\NetttToolsServiceProvider;
use Nettt\NetttTools\Support\Keychain;
use Nettt\NetttTools\Support\LoginLock;
use Nettt\NetttTools\Support\McpHttp;
use Nettt\NetttTools\Support\McpKey;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected string $loginLockPath = '';

    /**
     * Tests must never see or change the real login of whoever runs them, open
     * their browser or reach a real server. A process or request without a fake
     * therefore fails; the keychain is empty until a test says otherwise.
     */
    protected function setUp(): void
    {
        putenv(McpKey::ENVIRONMENT_VARIABLE);

        parent::setUp();

        Http::preventStrayRequests();
        Process::preventStrayProcesses();
        Process::fake([]);

        $this->loginLockPath = sys_get_temp_dir().'/nettt-tools-tests-'.bin2hex(random_bytes(6)).'.lock';

        $this->app->bind(Keychain::class, fn () => new Keychain('nettt-tools-tests-no-such-item'));
        $this->app->bind(LoginLock::class, fn () => new LoginLock($this->loginLockPath));
        $this->app->singleton(McpHttp::class, fn () => new McpHttp(Http::getFacadeRoot()));
    }

    protected function tearDown(): void
    {
        putenv(McpKey::ENVIRONMENT_VARIABLE);
        File::delete($this->loginLockPath);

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
