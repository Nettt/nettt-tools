<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Factory;
use Nettt\NetttTools\NetttToolsServiceProvider;
use Nettt\NetttTools\Support\Keychain;
use Nettt\NetttTools\Support\LoginLock;
use Nettt\NetttTools\Support\McpHttp;
use Orchestra\Testbench\Foundation\Application;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;

/**
 * Runs a command in a process of its own against server.php instead of the MCP:
 * php artisan.php <port> <keychain service> <lock file> <command> [arguments]
 */
require __DIR__.'/../../../vendor/autoload.php';

[, $port, $keychainService, $lockPath] = $argv;

$app = Application::create(
    resolvingCallback: static function ($app): void {
        $app['env'] = 'testing';
    },
    options: ['extra' => ['providers' => [NetttToolsServiceProvider::class], 'env' => ['APP_ENV=testing']]],
);

$app->bind(Keychain::class, fn () => new Keychain($keychainService));
$app->bind(LoginLock::class, fn () => new LoginLock($lockPath));
$app->singleton(McpHttp::class, fn () => new McpHttp((new Factory)->globalRequestMiddleware(
    fn (RequestInterface $request) => $request->withUri($request->getUri()->withScheme('http')->withHost('127.0.0.1')->withPort((int) $port)),
)));

$kernel = $app->make(Kernel::class);
$input = new ArgvInput(['artisan', ...array_slice($argv, 4)]);

exit($kernel->handle($input, new ConsoleOutput));
