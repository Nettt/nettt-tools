<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Nettt\NetttTools\Enums\EnvironmentWriteResult;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Support\EnvironmentChange;
use Nettt\NetttTools\Tests\Support\FakeMcp;

function mcpEnvoyer(): EnvoyerService
{
    return app(EnvoyerService::class);
}

it('sends the key of the shell in the header and an empty object without arguments', function () {
    FakeMcp::start(['list-projects' => [['projects' => [['id' => 1, 'name' => 'Test']]]]]);

    expect(mcpEnvoyer()->listProjects())->toBe([['id' => 1, 'name' => 'Test']]);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://mcp.n3ttt.nl/api/v1/tools/envoyer-list-projects-tool'
        && $request->hasHeader('Authorization', 'Bearer '.FakeMcp::KEY)
        && $request->hasHeader('Content-Type', 'application/json')
        && $request->body() === '{}');
});

it('prefers the mcp over the old token', function () {
    config()->set('nettt-tools.envoyer.token', 'old-token');
    FakeMcp::start(['list-projects' => [['projects' => []]]]);

    expect(mcpEnvoyer()->usesLegacyToken())->toBeFalse()
        ->and(mcpEnvoyer()->listProjects())->toBe([]);
});

it('lets the mcp search for a project', function () {
    $mcp = FakeMcp::start(['list-projects' => [['projects' => [['id' => 7]]], ['projects' => [['id' => 8]]], ['projects' => []]]]);

    expect(mcpEnvoyer()->findProjectByRepository('git@github.com:Nettt/site.git', GitProvider::GitHub)['id'])->toBe(7)
        ->and(mcpEnvoyer()->findProjectByDeploymentPath('/srv/www/sites/a.nl')['id'])->toBe(8)
        ->and(mcpEnvoyer()->findProjectByRepository('nettt/other'))->toBeNull()
        ->and($mcp->argumentsFor('list-projects'))->toBe([
            ['repository' => 'Nettt/site', 'provider' => 'github'],
            ['deployment_path' => '/srv/www/sites/a.nl'],
            ['repository' => 'nettt/other'],
        ]);
});

it('does not take an answer without projects for "does not exist"', function () {
    FakeMcp::start(['list-projects' => [['message' => 'odd']]]);

    mcpEnvoyer()->findProjectByRepository('nettt/site');
})->throws(EnvoyerApiException::class, 'has no `projects`');

it('creates a project', function () {
    $mcp = FakeMcp::start(['save-project' => [['project' => ['id' => 42]]]]);

    $project = mcpEnvoyer()->createProject('site', 'https://github.com/Nettt/site.git', 'main', 'https://site.nl', GitProvider::GitHub);

    expect($project['id'])->toBe(42)
        ->and($mcp->argumentsFor('save-project'))->toBe([[
            'name' => 'site',
            'provider' => 'github',
            'repository' => 'Nettt/site',
            'branch' => 'main',
            'type' => 'laravel-5',
            'retain_deployments' => 4,
            'composer' => true,
            'composer_dev' => true,
            'composer_quiet' => false,
            'monitor' => 'https://site.nl',
        ]]);
});

it('sends only what changes for a monitor and a deployment path', function () {
    $mcp = FakeMcp::start([
        'save-project' => [['project' => ['id' => 42]]],
        'get-project' => [['server' => ['id' => 9, 'ip_address' => 'vm06.nettt.nl', 'php_path' => '/usr/bin/php8.5']]],
        'save-server' => [['server' => ['id' => 9]]],
    ]);

    mcpEnvoyer()->updateProjectMonitor(42, 'https://new.nl');
    mcpEnvoyer()->updateServerDeploymentPath(42, 9, '/srv/www/sites/new.nl');

    expect($mcp->argumentsFor('save-project'))->toBe([['project_id' => 42, 'monitor' => 'https://new.nl']])
        ->and($mcp->argumentsFor('save-server'))->toBe([[
            'project_id' => 42,
            'server_id' => 9,
            'deployment_path' => '/srv/www/sites/new.nl',
            'composer_path' => 'composer',
        ]]);
});

it('fills an empty php path on a path change', function (array $phpPath) {
    $mcp = FakeMcp::start([
        'get-project' => [['server' => ['id' => 9, ...$phpPath]]],
        'save-server' => [['server' => ['id' => 9]]],
    ]);

    mcpEnvoyer()->updateServerDeploymentPath(42, 9, '/srv/www/sites/new.nl');

    expect($mcp->argumentsFor('save-server'))->toBe([[
        'project_id' => 42,
        'server_id' => 9,
        'deployment_path' => '/srv/www/sites/new.nl',
        'composer_path' => 'composer',
        'php_path' => 'php',
    ]]);
})->with([
    'empty' => [['php_path' => '']],
    'null' => [['php_path' => null]],
    'missing' => [[]],
]);

it('adds the vm06 server, reads its key and refreshes the connection', function () {
    $mcp = FakeMcp::start([
        'save-server' => [['server' => ['id' => 9]]],
        'get-project' => [['server' => ['id' => 9, 'public_key' => " ssh-rsa AAA \n"]]],
        'refresh-server' => [['server' => ['id' => 9, 'connection_status' => 'pending']]],
    ]);

    expect(mcpEnvoyer()->addServer(42, '/srv/www/sites/a.nl', 'php85')['id'])->toBe(9)
        ->and(mcpEnvoyer()->getServerPublicKey(42, 9))->toBe('ssh-rsa AAA');
    mcpEnvoyer()->refreshServerConnection(42, 9);

    expect($mcp->argumentsFor('save-server')[0])->toMatchArray([
        'project_id' => 42, 'name' => 'VM06', 'connect_as' => 'nettt', 'host' => '78.41.77.212', 'port' => 22222, 'php_version' => 'php85', 'php_path' => 'php', 'deployment_path' => '/srv/www/sites/a.nl',
    ])
        ->and($mcp->argumentsFor('get-project'))->toBe([['project_id' => 42, 'section' => 'servers', 'record_id' => 9]])
        ->and($mcp->argumentsFor('refresh-server'))->toBe([['project_id' => 42, 'server_id' => 9]]);
});

it('finds a server by its deployment path', function () {
    FakeMcp::start(['get-project' => [['servers' => [['id' => 1, 'deployment_path' => null], ['id' => 2, 'deployment_path' => '/srv/www/sites/a.nl/']]]]]);

    expect(mcpEnvoyer()->findServerByDeploymentPath(42, '/srv/www/sites/a.nl')['id'])->toBe(2)
        ->and(mcpEnvoyer()->findServerByDeploymentPath(42, '/srv/www/sites/b.nl'))->toBeNull();
});

it('creates both deployment hooks', function () {
    $mcp = FakeMcp::start(['get-project' => [['hooks' => []]], 'save-hook' => [['hook' => ['id' => 1]]]]);

    mcpEnvoyer()->createDeploymentHooks(42, 9);

    expect($mcp->argumentsFor('save-hook'))->toBe([
        [
            'project_id' => 42,
            'name' => 'Bash deploy',
            'script' => "cd {{ release }}\n\nphp artisan nettt:start --deploy",
            'action_id' => 2,
            'timing' => 'after',
            'run_as' => 'nettt',
            'server_ids' => [9],
        ],
        [
            'project_id' => 42,
            'name' => 'Invalidate and warm cache',
            'script' => "cd {{ release }}\n\nphp artisan nettt:start --optimize",
            'action_id' => 4,
            'timing' => 'after',
            'run_as' => 'nettt',
            'server_ids' => [9],
        ],
    ]);
});

it('skips a hook this server already has, but not one of another server', function () {
    $mcp = FakeMcp::start([
        'get-project' => [['hooks' => [
            ['name' => 'Bash deploy', 'servers' => [['id' => 9]]],
            ['name' => 'Invalidate and warm cache', 'servers' => [['id' => 8]]],
        ]]],
        'save-hook' => [['hook' => ['id' => 1]]],
    ]);

    mcpEnvoyer()->createDeploymentHooks(42, 9);

    expect(array_column($mcp->argumentsFor('save-hook'), 'name'))->toBe(['Invalidate and warm cache']);
});

it('accepts push-to-deploy only when the mcp confirms it', function () {
    $mcp = FakeMcp::start(['update-source' => [
        ['is_push_to_deploy_as_requested' => true],
        ['is_push_to_deploy_as_requested' => false, 'push_to_deploy_problem' => 'De webhook ontbreekt.'],
        ['is_push_to_deploy_as_requested' => false],
    ]]);

    mcpEnvoyer()->enablePushToDeploy(42);

    expect($mcp->argumentsFor('update-source'))->toBe([['project_id' => 42, 'push_to_deploy' => true]])
        ->and(fn () => mcpEnvoyer()->enablePushToDeploy(42))->toThrow(EnvoyerApiException::class, 'De webhook ontbreekt.')
        ->and(fn () => mcpEnvoyer()->enablePushToDeploy(42))->toThrow(EnvoyerApiException::class, 'push_to_deploy is still off');
});

it('starts a deployment once, also when envoyer does not show it yet', function () {
    $mcp = FakeMcp::start(['start-deployment' => [
        ['deployment' => ['id' => 58, 'status' => 'pending'], 'previous_deployment_id' => 57],
        ['deployment' => null, 'previous_deployment_id' => 58],
    ]]);

    expect(mcpEnvoyer()->deploy(42, 'main'))->toBe(['id' => 58, 'status' => 'pending'])
        ->and(mcpEnvoyer()->deploy(42, 'main'))->toBe([])
        ->and($mcp->argumentsFor('start-deployment')[0])->toBe(['project_id' => 42, 'branch' => 'main']);
});

it('follows a deployment with one look per interval', function () {
    Sleep::fake();
    $mcp = FakeMcp::start(['wait-for-deployment' => [
        ['status' => 'running', 'has_ended' => false, 'is_successful' => false, 'deployment' => ['id' => 11, 'status' => 'running']],
        'Envoyer is nu niet bereikbaar. Probeer het later opnieuw.',
        ['status' => 'finished', 'has_ended' => true, 'is_successful' => true, 'deployment' => ['id' => 11, 'status' => 'finished']],
    ]]);

    $seen = [];
    $deployment = mcpEnvoyer()->waitForDeployment(7, 11, 600, 10, function (array $deployment, int $elapsed) use (&$seen): void {
        $seen[] = "{$elapsed}:{$deployment['status']}";
    });

    expect(EnvoyerService::deploymentFinished($deployment))->toBeTrue()
        ->and($seen)->toBe(['0:running', '20:finished'])
        ->and($mcp->argumentsFor('wait-for-deployment')[0])->toBe(['project_id' => 7, 'deployment_id' => 11, 'timeout_seconds' => 0]);
    Sleep::assertSleptTimes(2);
});

it('counts every ended deployment that is not successful as failed', function () {
    FakeMcp::start(['wait-for-deployment' => [
        ['status' => 'a-new-status', 'has_ended' => true, 'is_successful' => false, 'deployment' => ['id' => 11]],
    ]]);

    $deployment = mcpEnvoyer()->waitForDeployment(7, 11, 600);

    expect(EnvoyerService::deploymentFailed($deployment))->toBeTrue()
        ->and(EnvoyerService::deploymentFinished($deployment))->toBeFalse();
});

it('reads the whole environment', function () {
    $mcp = FakeMcp::start(['read-environment' => [['has_environment' => true, 'contents' => "A=1\n"], ['has_environment' => false]]]);

    expect(mcpEnvoyer()->getEnvironment(42, 'secret'))->toBe("A=1\n")
        ->and(mcpEnvoyer()->getEnvironment(42, 'secret'))->toBe('')
        ->and($mcp->argumentsFor('read-environment')[0])->toBe(['project_id' => 42, 'encryption_key' => 'secret', 'include_values' => true]);
});

it('writes the environment in two calls, with the approval in between', function () {
    $mcp = FakeMcp::start(['update-environment' => [
        ['is_written' => false, 'added' => ['A'], 'changed' => ['B'], 'removed' => ['C'], 'warnings' => ['Let op.'], 'confirmation' => 'abc'],
        ['is_written' => true],
    ]]);
    $approved = null;

    $result = mcpEnvoyer()->updateEnvironment(42, 'secret', "A=1\nB=2", [9], function (EnvironmentChange $change) use (&$approved, $mcp): bool {
        $approved = $change;
        expect($mcp->calls)->toHaveCount(1);

        return true;
    });

    $arguments = [
        'project_id' => 42,
        'encryption_key' => 'secret',
        'env_contents' => "A=1\nB=2",
        'allow_removing_keys' => true,
        'server_ids' => [9],
    ];

    expect($result)->toBe(EnvironmentWriteResult::Written)
        ->and($approved)->toEqual(new EnvironmentChange(['A'], ['B'], ['C'], ['Let op.']))
        ->and($mcp->argumentsFor('update-environment'))->toBe([$arguments, [...$arguments, 'confirmation' => 'abc']]);
});

it('writes nothing without approval', function () {
    $mcp = FakeMcp::start(['update-environment' => [['is_written' => false, 'added' => ['A'], 'confirmation' => 'abc']]]);

    expect(mcpEnvoyer()->updateEnvironment(42, 'secret', 'A=1', [9], fn (): bool => false))->toBe(EnvironmentWriteResult::Declined)
        ->and($mcp->calls)->toHaveCount(1);
});

it('has nothing to write when the environment is already right', function () {
    $mcp = FakeMcp::start(['update-environment' => [['is_written' => false, 'added' => [], 'changed' => [], 'removed' => []]]]);

    expect(mcpEnvoyer()->updateEnvironment(42, 'secret', 'A=1', [9]))->toBe(EnvironmentWriteResult::Unchanged)
        ->and($mcp->calls)->toHaveCount(1);
});

it('refuses a risky change from a script', function (array $preview) {
    $mcp = FakeMcp::start(['update-environment' => [['is_written' => false, 'confirmation' => 'abc', ...$preview]]]);

    expect(fn () => mcpEnvoyer()->updateEnvironment(42, 'secret', 'A=1', [9]))
        ->toThrow(EnvoyerApiException::class, 'a person has to approve this')
        ->and($mcp->calls)->toHaveCount(1);
})->with([
    'another APP_KEY' => [['changed' => ['APP_KEY']]],
    'a removed key' => [['removed' => ['MAIL_HOST']]],
]);

it('does not confirm again when the environment changed in the meantime', function () {
    $mcp = FakeMcp::start(['update-environment' => [
        ['is_written' => false, 'changed' => ['A'], 'confirmation' => 'abc'],
        ['is_written' => false, 'changed' => ['A', 'B'], 'confirmation' => 'def'],
    ]]);

    expect(fn () => mcpEnvoyer()->updateEnvironment(42, 'secret', 'A=1', [9]))
        ->toThrow(EnvoyerApiException::class, 'nothing was written')
        ->and($mcp->calls)->toHaveCount(2);
});

it('changes single keys without reading a value', function () {
    $mcp = FakeMcp::start([
        'read-environment' => [['has_environment' => true]],
        'update-environment' => [['is_written' => false, 'changed' => ['APP_URL'], 'confirmation' => 'abc'], ['is_written' => true]],
    ]);

    expect(mcpEnvoyer()->setEnvironmentValues(42, 'secret', ['APP_URL' => 'https://a.nl'], [9]))->toBe(EnvironmentWriteResult::Written)
        ->and($mcp->argumentsFor('read-environment'))->toBe([['project_id' => 42, 'encryption_key' => 'secret']])
        ->and($mcp->argumentsFor('update-environment')[0])->toBe(['project_id' => 42, 'encryption_key' => 'secret', 'env_values' => ['APP_URL' => 'https://a.nl']]);
});

it('never makes an environment of only a few keys', function () {
    $mcp = FakeMcp::start(['read-environment' => [['has_environment' => false]]]);

    expect(mcpEnvoyer()->setEnvironmentValues(42, 'secret', ['APP_URL' => 'https://a.nl'], [9]))->toBe(EnvironmentWriteResult::NoEnvironment)
        ->and($mcp->tools())->toBe(['read-environment']);
});

it('passes on what the mcp refuses', function () {
    FakeMcp::start(['save-project' => ['Er is niets uitgevoerd. Het veld naam is verplicht.']]);

    mcpEnvoyer()->createProject('', 'nettt/site');
})->throws(EnvoyerApiException::class, 'Er is niets uitgevoerd. Het veld naam is verplicht.');

it('never repeats a write without a clear answer and says to look first', function (Closure $answer) {
    $mcp = FakeMcp::start(['start-deployment' => [$answer]]);

    expect(fn () => mcpEnvoyer()->deploy(42, 'main'))
        ->toThrow(EnvoyerApiException::class, 'Look in Envoyer first')
        ->and($mcp->calls)->toHaveCount(1);
})->with([
    'timeout' => [fn () => fn () => throw new ConnectionException('cURL error 28')],
    'server error' => [fn () => fn () => Http::response(['error' => 'boom'], 500)],
    'redirect' => [fn () => fn () => Http::response('', 302, ['Location' => 'https://example.com'])],
    'not the envelope' => [fn () => fn () => Http::response('<html></html>')],
    'text that is no json' => [fn () => fn () => Http::response(['result' => ['text' => 'ok', 'is_error' => false]])],
]);

it('explains a refused key without showing it', function (int $status, string $expected) {
    FakeMcp::start(['list-projects' => [fn () => Http::response(['error' => 'x'], $status)]]);

    try {
        mcpEnvoyer()->listProjects();
        $this->fail('Expected an exception.');
    } catch (EnvoyerApiException $e) {
        expect($e->getMessage())->toContain($expected)->not->toContain(FakeMcp::KEY)
            ->and($e->getStatusCode())->toBe($status);
    }
})->with([
    [401, 'nettt:mcp-login'],
    [404, 'not part of Envoyer'],
    [429, 'Wait a minute'],
    [503, 'Try again later'],
]);
