<?php

declare(strict_types=1);

namespace Nettt\NetttTools;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Factory;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Nettt\NetttTools\Commands\NetttInstallCommand;
use Nettt\NetttTools\Commands\NetttMcpLoginCommand;
use Nettt\NetttTools\Commands\NetttMcpLogoutCommand;
use Nettt\NetttTools\Commands\NetttMcpTestCommand;
use Nettt\NetttTools\Commands\NetttPullCommand;
use Nettt\NetttTools\Commands\NetttStartCommand;
use Nettt\NetttTools\Commands\NetttTestMailCommand;
use Nettt\NetttTools\Commands\NetttUpdateCommand;
use Nettt\NetttTools\Commands\NetttVm06ChangeDomainCommand;
use Nettt\NetttTools\Commands\NetttVm06NewSiteCommand;
use Nettt\NetttTools\Commands\NetttVm06PublishScriptsCommand;
use Nettt\NetttTools\Commands\NetttVm06RepairHostnamesCommand;
use Nettt\NetttTools\Services\DeploymentService;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Services\ErrorReporter;
use Nettt\NetttTools\Services\McpClient;
use Nettt\NetttTools\Services\McpLogin;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\QueryLogger;
use Nettt\NetttTools\Services\RuntimeContext;
use Nettt\NetttTools\Services\SkillsPublisher;
use Nettt\NetttTools\Services\SyncService;
use Nettt\NetttTools\Strategies\Sync\SelfHostedSyncStrategy;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Nettt\NetttTools\Support\ComposerScripts;
use Nettt\NetttTools\Support\McpHttp;
use Nettt\NetttTools\Support\ReleaseStacheCache;
use Nettt\NetttTools\Support\RemoteConnection;
use Nettt\NetttTools\Support\RequestGuards;
use Statamic\Statamic;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class NetttToolsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nettt-tools.php', 'nettt-tools');

        $this->configureReleaseStacheCache();
        $this->registerRemoteConnection();
        $this->registerSyncStrategy();
        $this->registerEnvoyerService();

        $this->app->singleton(ProjectDetector::class);
        $this->app->singleton(DeploymentService::class);
        $this->app->singleton(SyncService::class);
        $this->app->singleton(SkillsPublisher::class);
        $this->app->singleton(ErrorReporter::class);
        $this->app->singleton(QueryLogger::class);
        $this->app->singleton(RuntimeContext::class);
    }

    private static bool $installing = false;

    public function boot(): void
    {
        $this->registerErrorReporter();
        $this->registerRequestGuards();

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
                // Login to the Nettt MCP
                NetttMcpLoginCommand::class,
                NetttMcpLogoutCommand::class,
                NetttMcpTestCommand::class,
                // VM06 server management
                NetttVm06NewSiteCommand::class,
                NetttVm06ChangeDomainCommand::class,
                NetttVm06PublishScriptsCommand::class,
                NetttVm06RepairHostnamesCommand::class,
                // Test commands
                NetttTestMailCommand::class,
            ]);

            $this->app->booted(fn () => $this->autoInstallIfNeeded());
        }
    }

    private function registerRequestGuards(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'nettt-tools');

        $this->app->make('events')->listen(RouteMatched::class, RequestGuards::attach(...));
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
        $this->registerRuntimeListeners();

        $this->app->afterResolving(ExceptionHandler::class, function (object $handler): void {
            $this->attachReporterTo($handler);
        });

        if ($this->app->resolved(ExceptionHandler::class)) {
            try {
                $this->attachReporterTo($this->app->make(ExceptionHandler::class));
            } catch (Throwable) {
                // never let the reporter break boot
            }
        }

        if (config('nettt-tools.error_reporter.fatal_handler')) {
            $this->registerFatalHandler();
        }
    }

    /**
     * Packages such as Nova rebind the exception handler per request, so the
     * callback is attached to every handler instance the container hands out
     * rather than to the one that happened to exist at boot.
     */
    private function attachReporterTo(object $handler): void
    {
        if (! method_exists($handler, 'reportable')) {
            return;
        }

        $handler->reportable(function (Throwable $e): void {
            $this->app->make(ErrorReporter::class)->report($e);
        });

        if (config('nettt-tools.error_reporter.report_http_exceptions') && method_exists($handler, 'stopIgnoring')) {
            $handler->stopIgnoring(HttpException::class);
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

    private function registerRuntimeListeners(): void
    {
        try {
            $events = $this->app->make('events');

            $events->listen(CommandStarting::class, function (CommandStarting $event): void {
                $this->app->make(RuntimeContext::class)->setConsole(array_filter([
                    'type' => 'console',
                    'command' => $event->command,
                ]));
            });

            $events->listen(JobProcessing::class, function (JobProcessing $event): void {
                $this->app->make(RuntimeContext::class)->setJob(array_filter([
                    'type' => 'queue',
                    'job' => $event->job->resolveName(),
                    'queue' => $event->job->getQueue(),
                    'connection' => $event->connectionName,
                    'attempts' => $event->job->attempts(),
                ], fn ($value) => $value !== null && $value !== ''));
            });

            $clearJob = function (): void {
                $this->app->make(RuntimeContext::class)->clearJob();
            };
            $events->listen(JobProcessed::class, $clearJob);
            $events->listen(JobFailed::class, $clearJob);
        } catch (Throwable) {
            // the reporter must never break boot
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

    private function configureReleaseStacheCache(): void
    {
        ReleaseStacheCache::configure(
            $this->app['config'],
            $this->app->basePath(),
            class_exists(Statamic::class),
        );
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
        $this->app->singleton(McpHttp::class, fn () => new McpHttp(new Factory));
        $this->app->singleton(McpLogin::class);

        $this->app->singleton(EnvoyerService::class, fn () => new EnvoyerService(
            login: $this->app->make(McpLogin::class),
            client: $this->app->make(McpClient::class),
            legacyToken: (string) config('nettt-tools.envoyer.token'),
        ));
    }
}
