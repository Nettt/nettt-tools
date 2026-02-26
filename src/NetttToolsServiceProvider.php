<?php

declare(strict_types=1);

namespace Nettt\NetttTools;

use Illuminate\Support\ServiceProvider;
use Nettt\NetttTools\Commands\NetttInstallCommand;
use Nettt\NetttTools\Commands\NetttStartCommand;
use Nettt\NetttTools\Commands\NetttTestMailCommand;
use Nettt\NetttTools\Commands\NetttUpdateCommand;
use Nettt\NetttTools\Enums\DeploymentTarget;
use Nettt\NetttTools\Services\DeploymentService;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\SkillsPublisher;
use Nettt\NetttTools\Services\SyncService;
use Nettt\NetttTools\Strategies\Sync\LaravelCloudSyncStrategy;
use Nettt\NetttTools\Strategies\Sync\SelfHostedSyncStrategy;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Nettt\NetttTools\Support\CloudBucketConnection;
use Nettt\NetttTools\Support\CloudDatabaseConnection;
use Nettt\NetttTools\Support\RemoteConnection;

final class NetttToolsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nettt-tools.php', 'nettt-tools');

        $this->registerRemoteConnection();
        $this->registerCloudConnections();
        $this->registerSyncStrategy();

        $this->app->singleton(ProjectDetector::class);
        $this->app->singleton(DeploymentService::class);
        $this->app->singleton(SyncService::class);
        $this->app->singleton(SkillsPublisher::class);
    }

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
                // Test commands
                NetttTestMailCommand::class,
            ]);
        }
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

    private function registerCloudConnections(): void
    {
        $this->app->singleton(CloudBucketConnection::class, fn () => new CloudBucketConnection(
            bucket: config('nettt-tools.laravel_cloud.bucket.name'),
            region: config('nettt-tools.laravel_cloud.bucket.region', 'eu-central-1'),
            endpoint: config('nettt-tools.laravel_cloud.bucket.endpoint'),
            accessKey: config('nettt-tools.laravel_cloud.bucket.access_key'),
            secretKey: config('nettt-tools.laravel_cloud.bucket.secret_key'),
        ));

        $this->app->singleton(CloudDatabaseConnection::class, fn () => new CloudDatabaseConnection(
            databaseUrl: config('nettt-tools.laravel_cloud.database.url'),
        ));
    }

    private function registerSyncStrategy(): void
    {
        $this->app->singleton(SyncStrategy::class, function ($app) {
            $detector = $app->make(ProjectDetector::class);
            $target = $detector->detectDeploymentTarget();

            return match ($target) {
                DeploymentTarget::LaravelCloud => $app->make(LaravelCloudSyncStrategy::class),
                DeploymentTarget::SelfHosted => $app->make(SelfHostedSyncStrategy::class),
            };
        });
    }
}
