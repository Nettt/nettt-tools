<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\PendingCommand;
use Nettt\NetttTools\Commands\NetttVm06ChangeDomainCommand;
use Nettt\NetttTools\Tests\Support\FakeLogin;
use Nettt\NetttTools\Tests\Support\FakeMcp;

it('registers the nettt:vm06-change-domain command', function () {
    $commands = Artisan::all();

    expect($commands)->toHaveKey('nettt:vm06-change-domain');
});

it('has dry-run option', function () {
    $command = Artisan::all()['nettt:vm06-change-domain'];
    $definition = $command->getDefinition();

    expect($definition->hasOption('dry-run'))->toBeTrue();
});

it('requires old_domain and new_domain arguments', function () {
    $command = Artisan::all()['nettt:vm06-change-domain'];
    $definition = $command->getDefinition();

    expect($definition->hasArgument('old_domain'))->toBeTrue();
    expect($definition->getArgument('old_domain')->isRequired())->toBeTrue();
    expect($definition->hasArgument('new_domain'))->toBeTrue();
    expect($definition->getArgument('new_domain')->isRequired())->toBeTrue();
});

it('has an alias option', function () {
    $definition = Artisan::all()['nettt:vm06-change-domain']->getDefinition();

    expect($definition->hasOption('alias'))->toBeTrue()
        ->and($definition->getOption('alias')->isArray())->toBeTrue();
});

it('refuses a change to the domain the site already runs on', function () {
    Process::fake();

    $this->artisan('nettt:vm06-change-domain', ['old_domain' => 'www.nettt.nl', 'new_domain' => 'nettt.nl'])
        ->expectsOutputToContain('already the canonical domain')
        ->assertFailed();

    Process::assertNothingRan();
});

it('previews the craithlab go-live with www, apex redirect and aliases', function () {
    FakeMcp::start(['list-projects' => [['projects' => []]]]);

    Process::fake([
        '*echo ok*' => Process::result('ok'),
        '*test -d*test.craithlab.com*' => Process::result('EXISTS'),
        '*test -d*' => Process::result('NOT_FOUND'),
        '*ifconfig.me*' => Process::result("SERVER=78.41.77.212\nDOMAIN=78.41.77.212"),
        '*sudo test -f*test.craithlab.com.conf*' => Process::result(file_get_contents(__DIR__.'/../Fixtures/nginx/test.craithlab.com.conf')),
        '*php -d display_errors=0*' => Process::result('{"transport":"smtp","host":"127.0.0.1","port":"2525"}'),
    ]);

    $this->artisan('nettt:vm06-change-domain', [
        'old_domain' => 'test.craithlab.com',
        'new_domain' => 'craithlab.com',
        '--alias' => ['store.craithlab.com', 'qr.craithlab.com'],
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('De mailinstelling verwijst naar een lokale SMTP-server of mailvanger')
        ->expectsOutputToContain('server_name www.craithlab.com store.craithlab.com qr.craithlab.com;')
        ->expectsOutputToContain("'www.craithlab.com' 'craithlab.com' 'store.craithlab.com' 'qr.craithlab.com'")
        ->assertSuccessful();

    foreach (['www.craithlab.com', 'craithlab.com', 'store.craithlab.com', 'qr.craithlab.com'] as $hostname) {
        Process::assertRan(fn ($process) => str_contains((string) $process->command, 'dig +short')
            && str_contains((string) $process->command, $hostname));
    }
});

it('points APP_URL to the new domain and rebuilds the caches of the live release', function () {
    $command = NetttVm06ChangeDomainCommand::refreshServerApplicationCommand(
        'www.vriendzaam.nl',
        '/srv/www/sites/www.vriendzaam.nl',
    );

    expect($command)->toStartWith("cd '/srv/www/sites/www.vriendzaam.nl' && ")
        ->and($command)->toContain("'s#^APP_URL=.*#APP_URL=https://www.vriendzaam.nl#'")
        ->and($command)->toContain("'s#^REMOTE_SITE_FOLDER=.*#REMOTE_SITE_FOLDER=www.vriendzaam.nl#'")
        ->and($command)->toContain('rm -rf bootstrap/cache/stache')
        ->and($command)->toContain('php artisan optimize:clear && php artisan optimize')
        ->and($command)->toContain('php please stache:warm');
});

it('can run without prompts', function () {
    $definition = Artisan::all()['nettt:vm06-change-domain']->getDefinition();

    expect($definition->hasOption('force'))->toBeTrue()
        ->and($definition->hasOption('envoyer-key'))->toBeTrue();
});

/**
 * vm06 answers as if the domain change on the server is already done, so a run
 * goes straight to Envoyer.
 */
function prepareDomainChange(object $test, array $completed = [], ?FakeLogin $login = null): void
{
    $test->originalBasePath = base_path();
    $test->basePath = sys_get_temp_dir().'/nettt-tools-change-domain-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($test->basePath);
    app()->setBasePath($test->basePath);

    File::put($test->basePath.'/.nettt-vm06-domain-change-state.json', json_encode([
        'domain' => 'www.example.nl',
        'slug' => 'www.example.nl',
        'started_at' => '2026-12-30T12:00:00+01:00',
        'completed' => array_fill_keys(['domain_changed_on_server', 'server_application_refreshed', ...$completed], true),
        'data' => [],
    ]));

    if ($login !== null) {
        return;
    }

    Process::fake([
        '*find-generic-password*' => Process::result(exitCode: 44),
        '*test -d*' => Process::result('EXISTS'),
        '*' => Process::result('ok'),
    ]);
}

function vm06IsReady(string $command): mixed
{
    return Process::result(str_contains($command, 'test -d') ? 'EXISTS' : 'ok');
}

function changeDomainProject(string $path, string $host = '78.41.77.212'): array
{
    return ['id' => 42, 'name' => 'example', 'branch' => 'main', 'servers' => [['id' => 9, 'ip_address' => $host, 'deployment_path' => $path]]];
}

function runDomainChange(array $options = []): PendingCommand
{
    return test()->artisan('nettt:vm06-change-domain', ['old_domain' => 'test.example.nl', 'new_domain' => 'example.nl', ...$options]);
}

afterEach(function () {
    if (isset($this->originalBasePath)) {
        $this->app->setBasePath($this->originalBasePath);
        File::deleteDirectory($this->basePath);
    }
});

it('changes the domain in envoyer through the mcp without prompts', function () {
    prepareDomainChange($this);
    $mcp = FakeMcp::start([
        'list-projects' => [['projects' => [changeDomainProject('/srv/www/sites/test.example.nl')]]],
        'get-project' => [['server' => ['id' => 9, 'php_path' => 'php']]],
        'save-server' => [['server' => ['id' => 9]]],
        'save-project' => [['project' => ['id' => 42]]],
        'read-environment' => [['has_environment' => true]],
        'update-environment' => [
            ['is_written' => false, 'changed' => ['APP_URL', 'REMOTE_SITE_FOLDER'], 'confirmation' => 'abc'],
            ['is_written' => true],
        ],
        'start-deployment' => [['deployment' => ['id' => 501]]],
    ]);

    runDomainChange(['--force' => true, '--envoyer-key' => 'secret'])
        ->expectsOutputToContain('Changed: APP_URL, REMOTE_SITE_FOLDER')
        ->expectsOutputToContain('APP_URL set to https://www.example.nl')
        ->expectsOutputToContain('Deployment started (ID: 501)')
        ->doesntExpectOutputToContain('No route to host')
        ->assertSuccessful();

    expect($mcp->tools())->toBe([
        'list-projects', 'get-project', 'save-server', 'save-project', 'read-environment', 'update-environment', 'update-environment', 'start-deployment',
    ])
        ->and($mcp->argumentsFor('save-server')[0]['deployment_path'])->toBe('/srv/www/sites/www.example.nl')
        ->and($mcp->argumentsFor('save-project')[0])->toBe(['project_id' => 42, 'monitor' => 'https://www.example.nl'])
        ->and($mcp->argumentsFor('update-environment')[1])->toBe([
            'project_id' => 42,
            'encryption_key' => 'secret',
            'env_values' => ['APP_URL' => 'https://www.example.nl', 'REMOTE_SITE_FOLDER' => 'www.example.nl'],
            'confirmation' => 'abc',
        ]);
});

it('stops a run without prompts on a risky environment change', function (array $options, array $preview) {
    prepareDomainChange($this);
    $mcp = FakeMcp::start([
        'list-projects' => [['projects' => [changeDomainProject('/srv/www/sites/test.example.nl')]]],
        'get-project' => [['server' => ['id' => 9, 'php_path' => 'php']]],
        'save-server' => [['server' => ['id' => 9]]],
        'save-project' => [['project' => ['id' => 42]]],
        'read-environment' => [['has_environment' => true]],
        'update-environment' => [['is_written' => false, 'confirmation' => 'abc', ...$preview]],
    ]);

    runDomainChange(['--envoyer-key' => 'secret', ...$options])
        ->expectsOutputToContain('nobody is here to confirm that')
        ->assertFailed();

    expect($mcp->argumentsFor('update-environment'))->toHaveCount(1)
        ->and($mcp->argumentsFor('start-deployment'))->toBe([])
        ->and(File::exists($this->basePath.'/.nettt-vm06-domain-change-state.json'))->toBeTrue();
})->with([
    'forced' => [['--force' => true]],
    'no interaction' => [['--no-interaction' => true]],
])->with([
    'APP_KEY' => [['changed' => ['APP_KEY']]],
    'removed key' => [['removed' => ['DB_HOST']]],
]);

it('finds the project under the new path on a re-run', function () {
    prepareDomainChange($this, ['envoyer_path_updated', 'envoyer_monitor_updated']);
    $mcp = FakeMcp::start([
        'list-projects' => [fn (array $arguments): array => ['projects' => $arguments['deployment_path'] === '/srv/www/sites/www.example.nl'
            ? [changeDomainProject('/srv/www/sites/www.example.nl')]
            : []]],
        'read-environment' => [['has_environment' => true]],
        'update-environment' => [['is_written' => false, 'changed' => ['APP_URL'], 'confirmation' => 'abc'], ['is_written' => true]],
        'start-deployment' => [['deployment' => null]],
    ]);

    runDomainChange()
        ->expectsQuestion('Envoyer environment encryption key', 'secret')
        ->expectsConfirmation('Write these keys to the environment in Envoyer?', 'yes')
        ->expectsConfirmation('Update REMOTE_SITE_FOLDER in your local .env and .env.example?', 'no')
        ->expectsOutputToContain('Deployment started')
        ->assertSuccessful();

    expect($mcp->argumentsFor('start-deployment'))->toHaveCount(1);
});

it('stops before it touches the server when this mac is not logged in and nobody can be asked', function (array $options) {
    config()->set('nettt-tools.envoyer.token', null);
    $login = FakeLogin::start();

    runDomainChange($options)
        ->expectsOutputToContain('php artisan nettt:mcp-login')
        ->assertFailed();

    expect(array_column($login->processes, 'command'))->each(fn ($command) => $command->toContain('find-generic-password'));
})->with([
    '--force' => [['--force' => true]],
    'no terminal' => [['--no-interaction' => true]],
]);

it('stops when the login is refused instead of changing the domain without envoyer or with the old token', function () {
    $login = FakeLogin::start(vm06IsReady(...))->loggedIn();
    prepareDomainChange($this, login: $login);
    config()->set('nettt-tools.envoyer.token', 'old-token');
    FakeMcp::startWithoutKey(['list-projects' => [fn () => Http::response(['error' => 'x'], 401)]]);

    runDomainChange(['--force' => true])
        ->expectsOutputToContain('Log in again with `php artisan nettt:mcp-login`')
        ->doesntExpectOutputToContain('All pre-flight checks passed')
        ->assertFailed();

    expect($login->events)->toBe(['token refresh_token', 'store access-2']);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'envoyer.io'));
});

it('offers the login on the spot and goes on', function () {
    $login = FakeLogin::start(vm06IsReady(...))->browserAgrees();
    prepareDomainChange($this, login: $login);
    config()->set('nettt-tools.envoyer.token', null);
    $mcp = FakeMcp::startWithoutKey(['list-projects' => [['projects' => []]]]);

    runDomainChange()
        ->expectsOutputToContain('You are not logged in to the Nettt MCP')
        ->expectsConfirmation('Log in now? Your browser opens.', 'yes')
        ->expectsOutputToContain('The Nettt MCP knows you as Kevin (Envoyer)')
        ->expectsOutputToContain('No Envoyer project found')
        ->expectsConfirmation('Update REMOTE_SITE_FOLDER in your local .env and .env.example?', 'no')
        ->assertSuccessful();

    expect($login->events)->toBe(['open', 'token authorization_code', 'store access-1'])
        ->and($mcp->tools())->toContain('list-projects');
});

it('points out a server that is still on the hostname and keeps that host', function () {
    prepareDomainChange($this);
    $mcp = FakeMcp::start([
        'list-projects' => [['projects' => [changeDomainProject('/srv/www/sites/test.example.nl', 'vm06.nettt.nl')]]],
        'get-project' => [['server' => ['id' => 9, 'php_path' => 'php']]],
        'save-server' => [['server' => ['id' => 9]]],
        'save-project' => [['project' => ['id' => 42]]],
        'read-environment' => [['has_environment' => false]],
        'start-deployment' => [['deployment' => ['id' => 501]]],
    ]);

    runDomainChange(['--force' => true, '--envoyer-key' => 'secret'])
        ->expectsOutputToContain('change it in Envoyer to the IPv4 address 78.41.77.212')
        ->assertSuccessful();

    expect($mcp->argumentsFor('save-server')[0])->not->toHaveKey('host');
});
