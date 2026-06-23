<?php

declare(strict_types=1);

namespace Nettt\NetttTools;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Nettt\NetttTools\Commands\NetttInstallCommand;
use Nettt\NetttTools\Commands\NetttPullCommand;
use Nettt\NetttTools\Commands\NetttStartCommand;
use Nettt\NetttTools\Commands\NetttTestMailCommand;
use Nettt\NetttTools\Commands\NetttUpdateCommand;
use Nettt\NetttTools\Commands\NetttVm06ChangeDomainCommand;
use Nettt\NetttTools\Commands\NetttVm06NewSiteCommand;
use Nettt\NetttTools\Commands\NetttVm06PublishScriptsCommand;
use Nettt\NetttTools\Services\DeploymentService;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Services\ErrorReporter;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\QueryLogger;
use Nettt\NetttTools\Services\SkillsPublisher;
use Nettt\NetttTools\Services\SyncService;
use Throwable;
use Nettt\NetttTools\Strategies\Sync\SelfHostedSyncStrategy;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Nettt\NetttTools\Support\ComposerScripts;
use Nettt\NetttTools\Support\RemoteConnection;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\HttpKernel\Exception\HttpException;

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
        $this->app->singleton(ErrorReporter::class);
        $this->app->singleton(QueryLogger::class);
    }

    private static bool $installing = false;

    public function boot(): void
    {
        $this->registerErrorReporter();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/nettt-tools.php' => config_path('nettt-tools.php'),
            ], 'nettt-tools-config');

            $this->commands([
                // Deployment commands
                NetttInstallCommand::class,
                NetttStartCommand::class,
                NetttUpdateCommand::class,
                NetttPullCommand::class,
                // VM06 server management
                NetttVm06NewSiteCommand::class,
                NetttVm06ChangeDomainCommand::class,
                NetttVm06PublishScriptsCommand::class,
                // Test commands
                NetttTestMailCommand::class,
            ]);

            $this->app->booted(fn () => $this->autoInstallIfNeeded());
        }
    }

    private function registerErrorReporter(): void
    {
        if (! config('nettt-tools.error_reporter.enabled')) {
            return;
        }

        if (! ErrorReporter::isReportableEnvironment()) {
            return;
        }

        $this->registerQueryListener();

        try {
            $handler = $this->app->make(ExceptionHandler::class);
        } catch (Throwable) {
            return;
        }

        if (! method_exists($handler, 'reportable')) {
            return;
        }

        $handler->reportable(function (Throwable $e): void {
            $this->app->make(ErrorReporter::class)->report($e);
        });

        if (config('nettt-tools.error_reporter.report_http_exceptions') && method_exists($handler, 'stopIgnoring')) {
            $handler->stopIgnoring(HttpException::class);
        }

        if (config('nettt-tools.error_reporter.fatal_handler')) {
            $this->registerFatalHandler();
        }
    }

    private function registerFatalHandler(): void
    {
        register_shutdown_function(function (): void {
            $error = error_get_last();
            if ($error === null) {
                return;
            }

            try {
                $this->app->make(ErrorReporter::class)->reportFatalNow($error);
            } catch (Throwable) {
                // never let the reporter break shutdown
            }
        });
    }

    private function registerQueryListener(): void
    {
        try {
            DB::listen(function (QueryExecuted $event): void {
                $this->app->make(QueryLogger::class)->record($event);
            });
        } catch (Throwable) {
            // database may be unavailable during early boot; skip silently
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
