<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Illuminate\Testing\PendingCommand;
use Laravel\Prompts\Prompt;
use Nettt\NetttTools\Commands\NetttVm06NewSiteCommand;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Support\Vm06SiteState;
use Nettt\NetttTools\Tests\Support\FakeLogin;
use Nettt\NetttTools\Tests\Support\FakeMcp;

it('registers the nettt:vm06-new-site command', function () {
    $commands = Artisan::all();

    expect($commands)->toHaveKey('nettt:vm06-new-site');
});

it('has dry-run option', function () {
    $command = Artisan::all()['nettt:vm06-new-site'];
    $definition = $command->getDefinition();

    expect($definition->hasOption('dry-run'))->toBeTrue();
});

it('requires domain and slug arguments', function () {
    $command = Artisan::all()['nettt:vm06-new-site'];
    $definition = $command->getDefinition();

    expect($definition->hasArgument('domain'))->toBeTrue();
    expect($definition->getArgument('domain')->isRequired())->toBeTrue();
    expect($definition->hasArgument('slug'))->toBeTrue();
    expect($definition->getArgument('slug')->isRequired())->toBeTrue();
});

it('has an alias option', function () {
    $definition = Artisan::all()['nettt:vm06-new-site']->getDefinition();

    expect($definition->hasOption('alias'))->toBeTrue()
        ->and($definition->getOption('alias')->isArray())->toBeTrue();
});

it('rejects hostnames that break the www rule before touching anything', function (string $domain, array $aliases) {
    Process::fake();

    $this->artisan('nettt:vm06-new-site', ['domain' => $domain, 'slug' => 'craithlab', '--alias' => $aliases])
        ->assertFailed();

    Process::assertNothingRan();
})->with([
    'www on a subdomain' => ['www.store.craithlab.com', []],
    'www alias' => ['craithlab.com', ['www.store.craithlab.com']],
    'apex alias' => ['test.craithlab.com', ['craithlab.com']],
]);

function fakeNewSiteDryRun(string $remote): void
{
    config()->set('nettt-tools.envoyer.token', 'test-token');

    Http::fake([
        'envoyer.io/api/projects' => Http::response(['projects' => [
            ['id' => 1, 'name' => 'old-bitbucket-site', 'provider' => 'bitbucket', 'plain_repository' => 'nettt/louisraemaekers'],
        ]]),
    ]);

    withoutLogin();
    Process::fake([
        '*remote.origin.url*' => Process::result($remote),
        '*echo ok*' => Process::result('ok'),
        '*test -d*' => Process::result('NOT_FOUND'),
    ]);
}

function runNewSiteDryRun(array $options = []): PendingCommand
{
    return test()->artisan('nettt:vm06-new-site', [
        'domain' => 'louisraemaekers.n3ttt.nl',
        'slug' => 'louisraemaekers',
        '--dry-run' => true,
        ...$options,
    ]);
}

it('has a provider option', function () {
    $definition = Artisan::all()['nettt:vm06-new-site']->getDefinition();

    expect($definition->hasOption('provider'))->toBeTrue();
});

it('creates a github project for a github remote', function () {
    fakeNewSiteDryRun("git@github.com:Nettt/louisraemaekers.git\n");

    runNewSiteDryRun()
        ->expectsQuestion('GitHub repository', 'Nettt/louisraemaekers')
        ->expectsQuestion('Git branch', 'main')
        ->expectsQuestion('Project type', 'statamic')
        ->expectsConfirmation('Create database?', 'no')
        ->expectsOutputToContain('Project does not exist in Envoyer yet')
        ->expectsOutputToContain('Create project with GitHub repo Nettt/louisraemaekers')
        ->assertSuccessful();
});

it('keeps bitbucket for a bitbucket remote', function () {
    fakeNewSiteDryRun('git@ssh.bitbucket.org:nettt/ols-2027.git');

    runNewSiteDryRun()
        ->expectsQuestion('Bitbucket repository', 'nettt/ols-2027')
        ->expectsQuestion('Git branch', 'main')
        ->expectsQuestion('Project type', 'statamic')
        ->expectsConfirmation('Create database?', 'no')
        ->expectsOutputToContain('Create project with Bitbucket repo nettt/ols-2027')
        ->assertSuccessful();
});

it('lets --provider override the detected provider', function () {
    fakeNewSiteDryRun('git@ssh.bitbucket.org:nettt/louisraemaekers.git');

    runNewSiteDryRun(['--provider' => 'GitHub'])
        ->expectsQuestion('GitHub repository', 'Nettt/louisraemaekers')
        ->expectsQuestion('Git branch', 'main')
        ->expectsQuestion('Project type', 'statamic')
        ->expectsConfirmation('Create database?', 'no')
        ->expectsOutputToContain('Project does not exist in Envoyer yet')
        ->expectsOutputToContain('Create project with GitHub repo Nettt/louisraemaekers')
        ->assertSuccessful();
});

it('asks for the provider when the remote does not tell', function () {
    fakeNewSiteDryRun('');

    runNewSiteDryRun()
        ->expectsQuestion('Git provider', 'github')
        ->expectsQuestion('GitHub repository', 'Nettt/louisraemaekers')
        ->expectsQuestion('Git branch', 'main')
        ->expectsQuestion('Project type', 'statamic')
        ->expectsConfirmation('Create database?', 'no')
        ->expectsOutputToContain('Create project with GitHub repo Nettt/louisraemaekers')
        ->assertSuccessful();
});

it('rejects an unknown provider before touching anything', function () {
    config()->set('nettt-tools.envoyer.token', 'test-token');
    Process::fake();

    runNewSiteDryRun(['--provider' => 'gitlab'])
        ->expectsOutputToContain('Invalid --provider')
        ->assertFailed();

    Process::assertNothingRan();
});

it('suggests the repository of the origin remote or the nettt account on the provider', function (?string $remote, GitProvider $provider, string $expected) {
    expect(NetttVm06NewSiteCommand::defaultRepository($remote, $provider, 'louisraemaekers'))->toBe($expected);
})->with([
    'github ssh remote' => ['git@github.com:Nettt/louisraemaekers.git', GitProvider::GitHub, 'Nettt/louisraemaekers'],
    'github https remote' => ['https://github.com/Nettt/louisraemaekers', GitProvider::GitHub, 'Nettt/louisraemaekers'],
    'bitbucket remote' => ['git@ssh.bitbucket.org:nettt/ols-2027.git', GitProvider::Bitbucket, 'nettt/ols-2027'],
    'no remote on github' => [null, GitProvider::GitHub, 'Nettt/louisraemaekers'],
    'no remote on bitbucket' => [null, GitProvider::Bitbucket, 'nettt/louisraemaekers'],
    'remote on another provider than chosen' => ['git@bitbucket.org:nettt/old-name.git', GitProvider::GitHub, 'Nettt/louisraemaekers'],
    'unknown host keeps the remote' => ['git@git.example.com:team/site.git', GitProvider::GitHub, 'team/site'],
]);

/**
 * A resume state in which everything up to push-to-deploy is done, so a run
 * goes straight to the first deployment and the content push.
 */
function prepareFirstDeploymentRun(object $test, array $completed = [], array $data = []): void
{
    $test->originalBasePath = base_path();
    $test->basePath = sys_get_temp_dir().'/nettt-tools-new-site-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($test->basePath.'/public/assets');
    File::ensureDirectoryExists($test->basePath.'/storage/app/public');
    app()->setBasePath($test->basePath);

    config()->set('nettt-tools.envoyer.token', 'test-token');
    config()->set('nettt-tools.remote.site_folder', null);

    $steps = [
        Vm06SiteState::STEP_SITE_CREATED,
        Vm06SiteState::STEP_ENVOYER_PROJECT_CREATED,
        Vm06SiteState::STEP_ENVOYER_SERVER_ADDED,
        Vm06SiteState::STEP_SSH_KEY_AUTHORIZED,
        Vm06SiteState::STEP_SERVER_CONNECTION_VERIFIED,
        Vm06SiteState::STEP_DEPLOYMENT_HOOKS_CREATED,
        Vm06SiteState::STEP_ENVOYER_ENV_SET,
        Vm06SiteState::STEP_PUSH_TO_DEPLOY_ENABLED,
        ...$completed,
    ];

    File::put($test->basePath.'/.nettt-vm06-state.json', json_encode([
        'domain' => 'louisraemaekers.n3ttt.nl',
        'slug' => 'louisraemaekers',
        'started_at' => '2026-11-23T12:00:00+01:00',
        'completed' => array_fill_keys($steps, true),
        'data' => ['envoyer_project_id' => 149301, 'envoyer_server_id' => 7, ...$data],
    ]));

    Sleep::fake();
}

/**
 * @param  list<string>  $events  Receives "deploy", "status:<status>" and "push:<target>" in the order they happen.
 * @param  array<int, list<string>>  $statuses  Status sequence per deployment id.
 */
function fakeEnvoyerFirstDeployment(array &$events, array $statuses, array $existingDeployments = []): void
{
    $deployments = $existingDeployments;
    $polls = [];

    Http::fake(function (Request $request) use (&$events, &$deployments, &$polls, $statuses) {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            $path === '/api/projects' => Http::response(['projects' => [
                ['id' => 149301, 'name' => 'louisraemaekers', 'provider' => 'github', 'plain_repository' => 'Nettt/louisraemaekers'],
            ]]),
            $path === '/api/projects/149301' => Http::response(['project' => ['id' => 149301, 'branch' => 'main', 'provider' => 'github']]),
            $path === '/api/projects/149301/servers/7' => Http::response(['server' => ['id' => 7]]),
            $path === '/api/projects/149301/deployments' && $request->method() === 'POST' => (function () use (&$events, &$deployments, $statuses) {
                $events[] = 'deploy';
                $id = collect(array_keys($statuses))->first(fn (int $id) => ! isset($deployments[$id]));
                $deployments[$id] = ['id' => $id, 'status' => 'pending'];

                return Http::response([]);
            })(),
            $path === '/api/projects/149301/deployments' => Http::response(['deployments' => array_values($deployments)]),
            (bool) preg_match('#^/api/projects/149301/deployments/(\d+)$#', $path, $match) => (function () use (&$events, &$polls, $statuses, $match) {
                $id = (int) $match[1];
                $index = $polls[$id] = ($polls[$id] ?? -1) + 1;
                $status = $statuses[$id][min($index, count($statuses[$id]) - 1)];
                $events[] = "status:{$status}";

                return Http::response(['deployment' => ['id' => $id, 'status' => $status]]);
            })(),
            default => Http::response(['message' => 'Unexpected request '.$request->method().' '.$path], 500),
        };
    });
}

/**
 * @param  list<string>  $events
 * @param  list<string>  $missingDirectories  Remote directories that do not exist (e.g. "shared").
 */
function fakeVm06ForContentPush(array &$events, array $missingDirectories = []): void
{
    $fakes = [
        '*remote.origin.url*' => Process::result('git@github.com:Nettt/louisraemaekers.git'),
        '*echo ok*' => Process::result('ok'),
        'rsync *' => function (PendingProcess $process) use (&$events) {
            preg_match('/\S+$/', (string) $process->command, $target);
            $events[] = 'push:'.$target[0];

            return Process::result();
        },
        'mysqldump *' => function () use (&$events) {
            $events[] = 'database';

            return Process::result();
        },
    ];

    foreach ($missingDirectories as $directory) {
        $fakes["*test -d*/louisraemaekers.n3ttt.nl/{$directory}'*"] = Process::result('NOT_FOUND', exitCode: 1);
    }

    Process::fake([
        ...$fakes,
        '*test -d*' => Process::result('EXISTS'),
        '*' => Process::result(),
    ]);
}

function runFirstDeployment(string $projectType = 'statamic'): PendingCommand
{
    return test()->artisan('nettt:vm06-new-site', ['domain' => 'louisraemaekers.n3ttt.nl', 'slug' => 'louisraemaekers'])
        ->expectsQuestion('GitHub repository', 'Nettt/louisraemaekers')
        ->expectsQuestion('Git branch', 'main')
        ->expectsQuestion('Project type', $projectType)
        ->expectsConfirmation('Create database?', 'no');
}

afterEach(function () {
    if (isset($this->originalBasePath)) {
        $this->app->setBasePath($this->originalBasePath);
        File::deleteDirectory($this->basePath);
    }
});

it('pushes the content only after the first deployment has finished, into the shared folder', function () {
    prepareFirstDeploymentRun($this);
    $events = [];
    fakeEnvoyerFirstDeployment($events, [501 => ['pending', 'running', 'running', 'finished']]);
    fakeVm06ForContentPush($events);

    runFirstDeployment()
        ->expectsOutputToContain('Waiting for deployment 501 to finish')
        ->expectsOutputToContain('First deployment 501 finished')
        ->expectsConfirmation('Push the local assets (public/assets) to production?', 'yes')
        ->expectsOutputToContain('Files pushed to production')
        ->assertSuccessful();

    expect($events)->toBe([
        'deploy',
        'status:pending',
        'status:running',
        'status:running',
        'status:finished',
        'push:testuser@test.example.com:/srv/www/sites/louisraemaekers.n3ttt.nl/shared/public/assets/',
    ])->and(File::exists($this->basePath.'/.nettt-vm06-state.json'))->toBeFalse();
});

it('pushes the database of a laravel project only after the first deployment has finished', function () {
    prepareFirstDeploymentRun($this);
    $events = [];
    fakeEnvoyerFirstDeployment($events, [501 => ['running', 'finished']]);
    fakeVm06ForContentPush($events);

    runFirstDeployment('laravel')
        ->expectsConfirmation('Push the local database and files (storage/app/public) to production?', 'yes')
        ->expectsOutputToContain('Database pushed to production')
        ->assertSuccessful();

    expect($events)->toBe([
        'deploy',
        'status:running',
        'status:finished',
        'database',
        'push:testuser@test.example.com:/srv/www/sites/louisraemaekers.n3ttt.nl/storage/app/public/',
    ]);
});

it('skips the content push and keeps the resume state when the first deployment fails', function () {
    prepareFirstDeploymentRun($this);
    $events = [];
    fakeEnvoyerFirstDeployment($events, [501 => ['running', 'error']]);
    fakeVm06ForContentPush($events);

    runFirstDeployment()
        ->expectsOutputToContain('First deployment 501 ended with status "error". The content push is skipped.')
        ->expectsOutputToContain('A re-run starts a new deployment')
        ->assertFailed();

    $state = json_decode(File::get($this->basePath.'/.nettt-vm06-state.json'), true);

    expect($events)->toBe(['deploy', 'status:running', 'status:error'])
        ->and($state['completed'])->not->toHaveKey(Vm06SiteState::STEP_FIRST_DEPLOYMENT_FINISHED)
        ->and($state['data']['first_deployment_id'])->toBe(501);
});

it('skips the content push when the first deployment does not finish in time', function () {
    prepareFirstDeploymentRun($this);
    $events = [];
    fakeEnvoyerFirstDeployment($events, [501 => ['running']]);
    fakeVm06ForContentPush($events);

    runFirstDeployment()
        ->expectsOutputToContain('First deployment 501 did not finish within 20 minutes (last status "running")')
        ->expectsOutputToContain('A re-run keeps waiting for this deployment')
        ->assertFailed();

    expect(array_filter($events, fn (string $event) => str_starts_with($event, 'push:')))->toBe([]);
});

it('starts a new deployment on a re-run after the first deployment failed', function () {
    prepareFirstDeploymentRun($this, [Vm06SiteState::STEP_FIRST_DEPLOYMENT_STARTED], ['first_deployment_id' => 501]);
    $events = [];
    fakeEnvoyerFirstDeployment(
        $events,
        [501 => ['error'], 502 => ['running', 'finished']],
        [501 => ['id' => 501, 'status' => 'error']],
    );
    fakeVm06ForContentPush($events);

    runFirstDeployment()
        ->expectsOutputToContain('Deployment 501 ended with status "error"; starting a new deployment.')
        ->expectsOutputToContain('First deployment 502 finished')
        ->expectsConfirmation('Push the local assets (public/assets) to production?', 'yes')
        ->assertSuccessful();

    expect($events)->toBe([
        'status:error',
        'deploy',
        'status:running',
        'status:finished',
        'push:testuser@test.example.com:/srv/www/sites/louisraemaekers.n3ttt.nl/shared/public/assets/',
    ]);
});

it('keeps waiting for a running first deployment on a re-run instead of starting another one', function () {
    prepareFirstDeploymentRun($this, [Vm06SiteState::STEP_FIRST_DEPLOYMENT_STARTED]);
    $events = [];
    fakeEnvoyerFirstDeployment(
        $events,
        [501 => ['running', 'finished']],
        [501 => ['id' => 501, 'status' => 'running']],
    );
    fakeVm06ForContentPush($events);

    runFirstDeployment()
        ->expectsOutputToContain('First deployment already started (ID: 501, resume)')
        ->expectsConfirmation('Push the local assets (public/assets) to production?', 'no')
        ->assertSuccessful();

    expect($events)->toBe(['status:running', 'status:finished']);
});

it('refuses to push when the deployment did not create the shared folder', function () {
    prepareFirstDeploymentRun($this);
    $events = [];
    fakeEnvoyerFirstDeployment($events, [501 => ['finished']]);
    fakeVm06ForContentPush($events, ['shared']);

    runFirstDeployment()
        ->expectsConfirmation('Push the local assets (public/assets) to production?', 'yes')
        ->expectsOutputToContain('/srv/www/sites/louisraemaekers.n3ttt.nl/shared does not exist on vm06')
        ->assertFailed();

    expect(array_filter($events, fn (string $event) => str_starts_with($event, 'push:')))->toBe([]);
});

it('stops with the command to run when this mac is not logged in and nobody can be asked', function () {
    config()->set('nettt-tools.envoyer.token', null);
    $login = FakeLogin::start();

    runNewSiteDryRun(['--no-interaction' => true])
        ->expectsOutputToContain('php artisan nettt:mcp-login')
        ->assertFailed();

    expect($login->events)->toBe([]);
});

it('stops when the login is declined or cancelled', function (string $answer, array $events) {
    config()->set('nettt-tools.envoyer.token', null);
    $login = FakeLogin::start()->browserSends(fn (array $page): array => ["/callback?error=access_denied&state={$page['state']}"]);

    runNewSiteDryRun()
        ->expectsConfirmation('Log in now? Your browser opens.', $answer)
        ->assertFailed();

    expect($login->events)->toBe($events);
})->with([
    'declined' => ['no', []],
    'cancelled in the browser' => ['yes', ['open']],
]);

it('offers a new login when the old one is refused, never the old token', function () {
    config()->set('nettt-tools.envoyer.token', 'test-token');
    $login = FakeLogin::start()->loggedIn(expiresIn: 30);
    $login->revokeEverything();

    runNewSiteDryRun()
        ->expectsOutputToContain('It has expired or was revoked')
        ->doesntExpectOutputToContain('That route will disappear')
        ->expectsConfirmation('Log in now? Your browser opens.', 'no')
        ->assertFailed();
});

it('points out the new route when only the old token is there', function () {
    fakeNewSiteDryRun('git@github.com:Nettt/louisraemaekers.git');

    runNewSiteDryRun()
        ->expectsOutputToContain('That route will disappear')
        ->expectsQuestion('GitHub repository', 'Nettt/louisraemaekers')
        ->expectsQuestion('Git branch', 'main')
        ->expectsQuestion('Project type', 'statamic')
        ->expectsConfirmation('Create database?', 'no')
        ->assertSuccessful();
});

/**
 * A run through the MCP in which only the environment, push-to-deploy and the
 * first deployment are left, or less when $completed says so.
 */
function prepareMcpRun(object $test, array $undone, array $data = []): void
{
    prepareFirstDeploymentRun($test, data: $data);
    config()->set('nettt-tools.envoyer.token', null);

    $path = $test->basePath.'/.nettt-vm06-state.json';
    $state = json_decode(File::get($path), true);
    $state['completed'] = array_diff_key($state['completed'], array_flip($undone));
    File::put($path, json_encode($state));
}

const NEW_SITE_PROJECT = ['id' => 149301, 'name' => 'louisraemaekers', 'provider' => 'github', 'branch' => 'main'];

it('sets up a complete new site through the mcp', function () {
    prepareMcpRun($this, [
        Vm06SiteState::STEP_ENVOYER_PROJECT_CREATED,
        Vm06SiteState::STEP_ENVOYER_SERVER_ADDED,
        Vm06SiteState::STEP_SSH_KEY_AUTHORIZED,
        Vm06SiteState::STEP_SERVER_CONNECTION_VERIFIED,
        Vm06SiteState::STEP_DEPLOYMENT_HOOKS_CREATED,
        Vm06SiteState::STEP_ENVOYER_ENV_SET,
        Vm06SiteState::STEP_PUSH_TO_DEPLOY_ENABLED,
    ]);
    File::put($this->basePath.'/.env', "APP_KEY=base64:x\nNETTT_MCP_KEY=nmt_wrongplace\nENVOYER_API_TOKEN=old\n");
    $events = [];
    Process::fake(['*find-generic-password*' => Process::result('9999999999:access-1:refresh-1')]);
    fakeVm06ForContentPush($events);
    $mcp = FakeMcp::start([
        'list-projects' => [['projects' => []]],
        'save-project' => [['project' => NEW_SITE_PROJECT]],
        'save-server' => [['server' => ['id' => 7]]],
        'refresh-server' => [['server' => ['id' => 7]]],
        'save-hook' => [['hook' => ['id' => 1]]],
        'get-project' => [fn (array $arguments): array => match ([$arguments['section'], isset($arguments['record_id'])]) {
            ['servers', false] => ['servers' => []],
            ['servers', true] => ['server' => ['id' => 7, 'public_key' => 'ssh-rsa AAA', 'connection_status' => 'successful']],
            ['hooks', false] => ['hooks' => []],
            ['deployments', false] => ['deployments' => []],
        }],
        'update-environment' => [
            ['is_written' => false, 'added' => ['APP_KEY', 'APP_URL'], 'changed' => [], 'removed' => [], 'warnings' => ['Envoyer vervangt het hele bestand.'], 'confirmation' => 'abc'],
            ['is_written' => true],
        ],
        'update-source' => [['is_push_to_deploy_as_requested' => true]],
        'start-deployment' => [['deployment' => ['id' => 501, 'status' => 'pending']]],
        'wait-for-deployment' => [
            ['status' => 'running', 'has_ended' => false, 'is_successful' => false],
            ['status' => 'finished', 'has_ended' => true, 'is_successful' => true],
        ],
    ]);

    runFirstDeployment()
        ->expectsQuestion('Envoyer environment encryption key', 'secret')
        ->expectsOutputToContain('Added: APP_KEY, APP_URL')
        ->expectsOutputToContain('Envoyer vervangt het hele bestand.')
        ->expectsConfirmation('Write these keys to the environment in Envoyer?', 'yes')
        ->expectsOutputToContain('Push-to-deploy enabled')
        ->expectsOutputToContain('First deployment 501 finished')
        ->expectsConfirmation('Push the local assets (public/assets) to production?', 'no')
        ->doesntExpectOutputToContain('nmt_')
        ->assertSuccessful();

    $environment = $mcp->argumentsFor('update-environment')[1];

    expect($environment['server_ids'])->toBe([7])
        ->and($environment['confirmation'])->toBe('abc')
        ->and($environment['env_contents'])->toContain('APP_URL=https://louisraemaekers.n3ttt.nl')
        ->and($environment['env_contents'])->not->toContain('NETTT_MCP_KEY')
        ->and($environment['env_contents'])->not->toContain('ENVOYER_API_TOKEN')
        ->and($mcp->argumentsFor('save-hook'))->toHaveCount(2)
        ->and($mcp->argumentsFor('start-deployment'))->toHaveCount(1);
});

it('stops when the environment is not approved', function () {
    prepareMcpRun($this, [Vm06SiteState::STEP_ENVOYER_ENV_SET]);
    $events = [];
    fakeVm06ForContentPush($events);
    $mcp = FakeMcp::start([
        'list-projects' => [['projects' => [NEW_SITE_PROJECT]]],
        'get-project' => [fn (array $arguments): array => isset($arguments['section']) ? ['server' => ['id' => 7]] : ['project' => NEW_SITE_PROJECT]],
        'update-environment' => [['is_written' => false, 'changed' => ['APP_KEY'], 'removed' => ['MAIL_HOST'], 'confirmation' => 'abc']],
    ]);

    runFirstDeployment()
        ->expectsQuestion('Envoyer environment encryption key', 'secret')
        ->expectsOutputToContain('Removed: MAIL_HOST')
        ->expectsConfirmation('Write these keys to the environment in Envoyer?', 'no')
        ->expectsOutputToContain('The environment was not written')
        ->assertFailed();

    expect($mcp->argumentsFor('update-environment'))->toHaveCount(1)
        ->and($mcp->argumentsFor('start-deployment'))->toBe([]);
});

it('picks up a deployment whose start got no clear answer instead of starting a second one', function () {
    prepareMcpRun($this, []);
    $events = [];
    fakeVm06ForContentPush($events);
    $hasStarted = false;
    $mcp = FakeMcp::start([
        'list-projects' => [['projects' => [NEW_SITE_PROJECT]]],
        'get-project' => [function (array $arguments) use (&$hasStarted): array {
            return match ($arguments['section'] ?? null) {
                null => ['project' => NEW_SITE_PROJECT],
                'servers' => ['server' => ['id' => 7]],
                'deployments' => ['deployments' => [
                    ...$hasStarted ? [['id' => 501, 'status' => 'running']] : [],
                    ['id' => 400, 'status' => 'finished'],
                ]],
            };
        }],
        'start-deployment' => [function () use (&$hasStarted) {
            $hasStarted = true;

            return Http::response('', 504);
        }],
        'wait-for-deployment' => [['status' => 'finished', 'has_ended' => true, 'is_successful' => true]],
    ]);

    runFirstDeployment()
        ->expectsOutputToContain('Look in Envoyer first')
        ->assertFailed();

    runFirstDeployment()
        ->expectsOutputToContain('First deployment already started (ID: 501, resume)')
        ->expectsConfirmation('Push the local assets (public/assets) to production?', 'no')
        ->assertSuccessful();

    expect($mcp->argumentsFor('start-deployment'))->toHaveCount(1);
});

it('starts again when the unclear start left no new deployment', function () {
    prepareMcpRun($this, [], ['deployment_id_before_first' => 400]);
    $events = [];
    fakeVm06ForContentPush($events);
    $mcp = FakeMcp::start([
        'list-projects' => [['projects' => [NEW_SITE_PROJECT]]],
        'get-project' => [fn (array $arguments): array => match ($arguments['section'] ?? null) {
            null => ['project' => NEW_SITE_PROJECT],
            'servers' => ['server' => ['id' => 7]],
            'deployments' => ['deployments' => [['id' => 400, 'status' => 'finished']]],
        }],
        'start-deployment' => [['deployment' => ['id' => 501]]],
        'wait-for-deployment' => [['status' => 'finished', 'has_ended' => true, 'is_successful' => true]],
    ]);

    runFirstDeployment()
        ->expectsConfirmation('Push the local assets (public/assets) to production?', 'no')
        ->assertSuccessful();

    expect($mcp->argumentsFor('start-deployment'))->toHaveCount(1);
});

it('builds the production environment with usable vm06 mail settings', function (
    ?string $env,
    string $expectedMailer,
): void {
    $basePath = base_path();
    $directory = sys_get_temp_dir().'/nettt-tools-production-env-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($directory);
    app()->setBasePath($directory);
    Prompt::fake();

    try {
        if ($env !== null) {
            File::put($directory.'/.env', $env);
        }

        $builder = new ReflectionMethod(NetttVm06NewSiteCommand::class, 'buildProductionEnv');
        $production = $builder->invoke(new NetttVm06NewSiteCommand, 'test.example.com', null);

        expect($production)->toContain("MAIL_MAILER={$expectedMailer}");

        if ($expectedMailer === 'sendmail') {
            expect($production)->not->toContain('MAIL_HOST=', 'MAIL_PORT=', 'MAIL_USERNAME=', 'MAIL_PASSWORD=', 'MAIL_URL=');
        }

        if ($expectedMailer === 'smtp') {
            expect($production)->toContain('MAIL_HOST=smtp.example.com', 'MAIL_PORT=587');
        }

        if ($env !== null) {
            expect(File::get($directory.'/.env'))->toBe($env);
        }
    } finally {
        app()->setBasePath($basePath);
        File::deleteDirectory($directory);
    }
})->with([
    'copied development SMTP' => ["MAIL_MAILER=smtp\nMAIL_HOST=127.0.0.1\nMAIL_PORT=2525\nMAIL_PASSWORD=local-only", 'sendmail'],
    'quoted local settings' => ["MAIL_MAILER='smtp'\nMAIL_HOST=\"Mailhog\" # dev\nMAIL_PORT=1025", 'sendmail'],
    'development URL' => ["MAIL_MAILER=smtp\nMAIL_URL=smtp://test:local-only@localhost:2525", 'sendmail'],
    'existing external SMTP' => ["MAIL_MAILER=smtp\nMAIL_HOST=smtp.example.com\nMAIL_PORT=587", 'smtp'],
    'no mail settings' => ['APP_NAME=Example', 'sendmail'],
    'no environment file' => [null, 'sendmail'],
    'local logging mailer' => ['MAIL_MAILER=log', 'sendmail'],
]);
