<?php

declare(strict_types=1);

namespace Nettt\NetttTools;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Nettt\NetttTools\Commands\NetttInstallCommand;
use Nettt\NetttTools\Commands\NetttStartCommand;
use Nettt\NetttTools\Commands\NetttTestMailCommand;
use Nettt\NetttTools\Commands\NetttUpdateCommand;
use Nettt\NetttTools\Commands\NetttVm06ChangeDomainCommand;
use Nettt\NetttTools\Commands\NetttVm06NewSiteCommand;
use Nettt\NetttTools\Services\DeploymentService;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\SkillsPublisher;
use Nettt\NetttTools\Services\SyncService;
use Nettt\NetttTools\Strategies\Sync\SelfHostedSyncStrategy;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Nettt\NetttTools\Support\ComposerScripts;
use Nettt\NetttTools\Support\RemoteConnection;
use Symfony\Component\Console\Output\ConsoleOutput;

final class NetttToolsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nettt-tools.php', 'nettt-tools');

        $this->registerRemoteConnection();
        $this->registerSyncStrategy();
        $this->registerEnvoyerService();

        $this->app->singleton(ProjectDetector::class);
        $this->app->singleton(DeploymentService::class);
        $this->app->singleton(SyncService::class);
        $this->app->singleton(SkillsPublisher::class);
    }

    private static bool $installing = false;

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/nettt-tools.php' => config_path('nettt-tools.php'),
            ], 'nettt-tools-config');

            $this->commands([
                // Deployment commands
                NetttInstallCommand::class,
                NetttStartCommand::class,
                NetttUpdateCommand::class,
                // VM06 server management
                NetttVm06NewSiteCommand::class,
                NetttVm06ChangeDomainCommand::class,
                // Test commands
                NetttTestMailCommand::class,
            ]);

            $this->app->booted(fn () => $this->autoInstallIfNeeded());
        }
    }

    private function autoInstallIfNeeded(): void
    {
        if (self::$installing) {
            return;
        }

        if ($this->app->runningUnitTests()) {
            return;
        }

        if (ComposerScripts::hasPostUpdateHook('nettt:update')) {
            return;
        }

        self::$installing = true;
        Artisan::call('nettt:install', ['--force' => true], new ConsoleOutput);
    }

    private function registerRemoteConnection(): void
    {
        $this->app->singleton(RemoteConnection::class, fn () => new RemoteConnection(
            host: config('nettt-tools.remote.host'),
            user: config('nettt-tools.remote.user'),
            port: (int) config('nettt-tools.remote.port'),
            basePath: config('nettt-tools.remote.base_path'),
            siteFolder: config('nettt-tools.remote.site_folder'),
        ));
    }

    private function registerSyncStrategy(): void
    {
        $this->app->singleton(SyncStrategy::class, SelfHostedSyncStrategy::class);
    }

    private function registerEnvoyerService(): void
    {
        $this->app->singleton(EnvoyerService::class, fn () => new EnvoyerService(
            token: (string) config('nettt-tools.envoyer.token'),
        ));
    }
}
