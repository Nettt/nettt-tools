<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Nettt\NetttTools\Enums\EnvironmentWriteResult;
use Nettt\NetttTools\Enums\GitProvider;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Services\McpClient;
use Nettt\NetttTools\Services\McpLogin;

beforeEach(function () {
    withoutLogin();
    $this->service = new EnvoyerService(app(McpLogin::class), app(McpClient::class), legacyToken: 'test-token');
});

it('lists projects', function () {
    Http::fake([
        'envoyer.io/api/projects' => Http::response(['projects' => [
            ['id' => 1, 'name' => 'Test'],
        ]]),
    ]);

    $projects = $this->service->listProjects();

    expect($projects)->toHaveCount(1)
        ->and($projects[0]['name'])->toBe('Test');
});

it('creates a project with correct parameters', function () {
    Http::fake([
        'envoyer.io/api/projects' => Http::response(['project' => [
            'id' => 42,
            'name' => 'my-project',
        ]]),
    ]);

    $project = $this->service->createProject('my-project', 'nettt/my-project.git', 'main');

    expect($project['id'])->toBe(42);

    Http::assertSent(function ($request) {
        return $request->url() === 'https://envoyer.io/api/projects'
            && $request['name'] === 'my-project'
            && $request['provider'] === 'bitbucket'
            && $request['repository'] === 'nettt/my-project'
            && $request['branch'] === 'main'
            && $request['type'] === 'laravel-5';
    });
});

it('sends the provider of the repository when creating a project', function (GitProvider $provider, string $repository, string $expected) {
    Http::fake([
        'envoyer.io/api/projects' => Http::response(['project' => [
            'id' => 43,
            'name' => 'louisraemaekers',
        ]]),
    ]);

    $this->service->createProject('louisraemaekers', $repository, 'main', provider: $provider);

    Http::assertSent(fn ($request) => $request->url() === 'https://envoyer.io/api/projects'
        && $request['provider'] === $provider->value
        && $request['repository'] === $expected);
})->with([
    'github ssh remote' => [GitProvider::GitHub, 'git@github.com:Nettt/louisraemaekers.git', 'Nettt/louisraemaekers'],
    'github https remote' => [GitProvider::GitHub, 'https://github.com/Nettt/louisraemaekers', 'Nettt/louisraemaekers'],
    'bitbucket ssh remote' => [GitProvider::Bitbucket, 'git@ssh.bitbucket.org:nettt/ols-2027.git', 'nettt/ols-2027'],
    'bitbucket owner/name' => [GitProvider::Bitbucket, 'nettt/ols-2027', 'nettt/ols-2027'],
]);

it('adds a server with vm06 defaults', function () {
    Http::fake([
        'envoyer.io/api/projects/42/servers' => Http::response(['server' => [
            'id' => 99,
            'name' => 'VM06',
        ]]),
    ]);

    $server = $this->service->addServer(42, '/srv/www/sites/test.n3ttt.nl', 'php85');

    expect($server['id'])->toBe(99);

    Http::assertSent(function ($request) {
        return $request['host'] === '78.41.77.212'
            && $request['port'] === '22222'
            && $request['connectAs'] === 'nettt'
            && $request['deploymentPath'] === '/srv/www/sites/test.n3ttt.nl'
            && $request['phpVersion'] === 'php85'
            && $request['phpPath'] === 'php'
            && $request['composerPath'] === 'composer';
    });
});

it('updates a server deployment path while preserving all other settings', function () {
    Http::fake([
        'envoyer.io/api/projects/42/servers/99' => Http::response(['server' => [
            'id' => 99,
            'name' => 'VM06',
            'connect_as' => 'nettt',
            'ip_address' => '78.41.77.212',
            'port' => '22222',
            'php_version' => 'php85',
            'receives_code_deployments' => true,
            'should_restart_fpm' => true,
            'deployment_path' => '/srv/www/sites/old.n3ttt.nl',
            'php_path' => '/usr/bin/php8.5',
            'composer_path' => 'composer',
        ]]),
    ]);

    $this->service->updateServerDeploymentPath(42, 99, '/srv/www/sites/new.be');

    Http::assertSent(function ($request) {
        return $request->method() === 'PUT'
            && str_ends_with($request->url(), '/projects/42/servers/99')
            && $request['deploymentPath'] === '/srv/www/sites/new.be'
            && $request['name'] === 'VM06'
            && $request['connectAs'] === 'nettt'
            && $request['host'] === '78.41.77.212'
            && $request['port'] === '22222'
            && $request['phpVersion'] === 'php85'
            && $request['receivesCodeDeployments'] === true
            && $request['restartFpm'] === true
            && $request['phpPath'] === '/usr/bin/php8.5'
            && $request['composerPath'] === 'composer';
    });
});

it('keeps the host of an existing server and fills an empty php path', function (array $phpPath) {
    Http::fake([
        'envoyer.io/api/projects/42/servers/99' => Http::response(['server' => [
            'id' => 99,
            'name' => 'VM06',
            'connect_as' => 'nettt',
            'ip_address' => 'vm06.nettt.nl',
            'port' => '22222',
            'php_version' => 'php85',
            'receives_code_deployments' => true,
            'should_restart_fpm' => true,
            'deployment_path' => '/srv/www/sites/old.n3ttt.nl',
            'composer_path' => 'composer',
            ...$phpPath,
        ]]),
    ]);

    $this->service->updateServerDeploymentPath(42, 99, '/srv/www/sites/new.be');

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && $request['host'] === 'vm06.nettt.nl'
        && $request['phpPath'] === 'php');
})->with([
    'empty' => [['php_path' => '']],
    'null' => [['php_path' => null]],
    'missing' => [[]],
]);

it('updates the project monitor while preserving composer settings', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => [
            'id' => 42,
            'name' => 'my-project',
            'retain_deployments' => 4,
            'install_dependencies' => true,
            'install_dev_dependencies' => false,
            'quiet_composer' => true,
        ]]),
    ]);

    $this->service->updateProjectMonitor(42, 'https://new.be');

    Http::assertSent(function ($request) {
        return $request->method() === 'PUT'
            && str_ends_with($request->url(), '/projects/42')
            && $request['name'] === 'my-project'
            && $request['monitor'] === 'https://new.be'
            && $request['retain_deployments'] === 4
            && $request['composer'] === true
            && $request['composer_dev'] === false
            && $request['composer_quiet'] === true;
    });
});

it('changes nothing when Envoyer leaves out a project setting', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => [
            'id' => 42,
            'name' => 'my-project',
            'retain_deployments' => 4,
            'install_dependencies' => true,
            'install_dev_dependencies' => false,
        ]]),
    ]);

    expect(fn () => $this->service->updateProjectMonitor(42, 'https://new.be'))
        ->toThrow(EnvoyerApiException::class, 'quiet_composer');

    Http::assertNotSent(fn ($request) => $request->method() === 'PUT');
});

it('never repeats a write without a clear answer and says to look first', function (Closure $answer) {
    Http::fake(['envoyer.io/api/projects/7/deployments' => $answer]);

    expect(fn () => $this->service->deploy(7, 'main'))
        ->toThrow(EnvoyerApiException::class, 'Look in Envoyer first');
})->with([
    'timeout' => [fn () => fn () => throw new ConnectionException('cURL error 28')],
    'server error' => [fn () => fn () => Http::response('', 502)],
]);

it('changes single environment keys and keeps the rest', function () {
    Http::fake([
        'envoyer.io/api/projects/42/environment' => Http::response(['environment' => "APP_KEY=x\nAPP_URL=https://old.nl\n"]),
    ]);

    expect($this->service->setEnvironmentValues(42, 'secret', ['APP_URL' => 'https://new.nl'], [9]))->toBe(EnvironmentWriteResult::Written)
        ->and($this->service->setEnvironmentValues(42, 'secret', ['APP_URL' => 'https://old.nl'], [9]))->toBe(EnvironmentWriteResult::Unchanged);

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && $request['key'] === 'secret'
        && $request['contents'] === "APP_KEY=x\nAPP_URL=https://new.nl\n"
        && $request['servers'] === [9]);
});

it('creates two deployment hooks', function () {
    Http::fake([
        'envoyer.io/api/projects/42/hooks' => Http::response([]),
    ]);

    $this->service->createDeploymentHooks(42, 99);

    Http::assertSentCount(2);

    Http::assertSent(function ($request) {
        return $request['name'] === 'Bash deploy'
            && $request['actionId'] === 2
            && $request['timing'] === 'after'
            && str_contains($request['script'], 'nettt:start --deploy');
    });

    Http::assertSent(function ($request) {
        return $request['name'] === 'Invalidate and warm cache'
            && $request['actionId'] === 4
            && $request['timing'] === 'after'
            && str_contains($request['script'], 'nettt:start --optimize');
    });
});

it('throws EnvoyerApiException on failed requests', function () {
    Http::fake([
        'envoyer.io/api/projects' => Http::response('Unauthorized', 401),
    ]);

    $this->service->listProjects();
})->throws(EnvoyerApiException::class);

it('finds project by deployment path', function () {
    Http::fake([
        'envoyer.io/api/projects' => Http::response(['projects' => [
            [
                'id' => 1,
                'name' => 'Project A',
                'servers' => [['deployment_path' => '/srv/www/sites/a.n3ttt.nl']],
            ],
            [
                'id' => 2,
                'name' => 'Project B',
                'servers' => [['deployment_path' => '/srv/www/sites/b.n3ttt.nl']],
            ],
        ]]),
    ]);

    $result = $this->service->findProjectByDeploymentPath('/srv/www/sites/b.n3ttt.nl');

    expect($result)->not->toBeNull()
        ->and($result['name'])->toBe('Project B');
});

it('returns null when project not found by deployment path', function () {
    Http::fake([
        'envoyer.io/api/projects' => Http::response(['projects' => [
            [
                'id' => 1,
                'name' => 'Project A',
                'servers' => [['deployment_path' => '/srv/www/sites/a.n3ttt.nl']],
            ],
        ]]),
    ]);

    $result = $this->service->findProjectByDeploymentPath('/srv/www/sites/nonexistent.n3ttt.nl');

    expect($result)->toBeNull();
});

it('finds project by repository', function () {
    Http::fake([
        'envoyer.io/api/projects' => Http::response(['projects' => [
            ['id' => 1, 'name' => 'Test', 'plain_repository' => 'nettt/test.git'],
            ['id' => 2, 'name' => 'Other', 'plain_repository' => 'nettt/other.git'],
        ]]),
    ]);

    $result = $this->service->findProjectByRepository('nettt/test.git');

    expect($result)->not->toBeNull()
        ->and($result['id'])->toBe(1)
        ->and($this->service->findProjectByRepository('nettt/test')['id'])->toBe(1);
});

it('finds a project by repository regardless of case', function () {
    Http::fake([
        'envoyer.io/api/projects' => Http::response(['projects' => [
            ['id' => 7, 'provider' => 'github', 'plain_repository' => 'Nettt/louisraemaekers'],
        ]]),
    ]);

    expect($this->service->findProjectByRepository('nettt/louisraemaekers')['id'] ?? null)->toBe(7);
});

it('only matches a project on the same provider when a provider is given', function () {
    Http::fake([
        'envoyer.io/api/projects' => Http::response(['projects' => [
            ['id' => 1, 'provider' => 'bitbucket', 'plain_repository' => 'nettt/site'],
            ['id' => 2, 'provider' => 'github', 'plain_repository' => 'Nettt/site'],
        ]]),
    ]);

    expect($this->service->findProjectByRepository('Nettt/site', GitProvider::GitHub)['id'] ?? null)->toBe(2)
        ->and($this->service->findProjectByRepository('nettt/site', GitProvider::Bitbucket)['id'] ?? null)->toBe(1)
        ->and($this->service->findProjectByRepository('nettt/other', GitProvider::GitHub))->toBeNull();
});

it('falls back to the ssh repository when plain_repository is missing', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => [
            'id' => 42,
            'provider' => 'bitbucket',
            'repository' => 'git@bitbucket.org:nettt/example.git',
            'branch' => 'main',
        ]]),
        'envoyer.io/api/projects/42/source' => Http::response([]),
        'envoyer.io/api/projects/42/deployment-hook' => Http::response([]),
    ]);

    $this->service->enablePushToDeploy(42);

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && str_ends_with($request->url(), '/projects/42/source')
        && $request['repository'] === 'nettt/example');
});

it('enables push to deploy', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => [
            'id' => 42,
            'provider' => 'bitbucket',
            'plain_repository' => 'nettt/example.git',
            'branch' => 'main',
        ]]),
        'envoyer.io/api/projects/42/source' => Http::response([]),
        'envoyer.io/api/projects/42/deployment-hook' => Http::response([]),
    ]);

    $this->service->enablePushToDeploy(42);

    Http::assertSent(function ($request) {
        return $request->method() === 'PUT'
            && str_ends_with($request->url(), '/projects/42/source')
            && $request['push_to_deploy'] === true
            && $request['repository'] === 'nettt/example';
    });

    Http::assertSent(function ($request) {
        return $request->method() === 'POST'
            && str_ends_with($request->url(), '/projects/42/deployment-hook');
    });
});

it('keeps the provider of the project when enabling push to deploy', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => [
            'id' => 42,
            'provider' => 'bitbucket',
            'plain_repository' => 'nettt/example',
            'branch' => 'main',
        ]]),
        'envoyer.io/api/projects/42/source' => Http::response([]),
        'envoyer.io/api/projects/42/deployment-hook' => Http::response([]),
    ]);

    $this->service->enablePushToDeploy(42);

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && str_ends_with($request->url(), '/projects/42/source')
        && $request['provider'] === 'bitbucket');
});

it('keeps github as provider when enabling push to deploy for a github project', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::sequence()
            ->push(['project' => [
                'id' => 42,
                'provider' => 'github',
                'repository' => 'git@github.com:Nettt/example.git',
                'plain_repository' => 'Nettt/example',
                'branch' => 'main',
                'push_to_deploy' => false,
            ]])
            ->push(['project' => [
                'id' => 42,
                'provider' => 'github',
                'plain_repository' => 'Nettt/example',
                'branch' => 'main',
                'push_to_deploy' => true,
            ]]),
        'envoyer.io/api/projects/42/source' => Http::response([]),
        'envoyer.io/api/projects/42/deployment-hook' => Http::response(['message' => 'Resource not found.'], 404),
    ]);

    $this->service->enablePushToDeploy(42);

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && str_ends_with($request->url(), '/projects/42/source')
        && $request['provider'] === 'github'
        && $request['repository'] === 'Nettt/example'
        && $request['push_to_deploy'] === true);
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/projects/42/deployment-hook'));
});

it('verifies push to deploy for a github project by reading the project back', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => [
            'id' => 42,
            'provider' => 'github',
            'plain_repository' => 'Nettt/example',
            'branch' => 'main',
            'push_to_deploy' => false,
        ]]),
        'envoyer.io/api/projects/42/source' => Http::response([]),
    ]);

    expect(fn () => $this->service->enablePushToDeploy(42))
        ->toThrow(EnvoyerApiException::class, 'push_to_deploy is still off');

    Http::assertSentCount(3);
});

it('accepts push_to_deploy as an integer flag', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => [
            'id' => 42,
            'provider' => 'github',
            'plain_repository' => 'Nettt/example',
            'branch' => 'main',
            'push_to_deploy' => 1,
        ]]),
        'envoyer.io/api/projects/42/source' => Http::response([]),
    ]);

    $this->service->enablePushToDeploy(42);

    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/projects/42/deployment-hook'));
});

it('still registers the deployment hook for a bitbucket project', function () {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => [
            'id' => 42,
            'provider' => 'bitbucket',
            'plain_repository' => 'nettt/example',
            'branch' => 'main',
        ]]),
        'envoyer.io/api/projects/42/source' => Http::response([]),
        'envoyer.io/api/projects/42/deployment-hook' => Http::response(['message' => 'Resource not found.'], 404),
    ]);

    expect(fn () => $this->service->enablePushToDeploy(42))
        ->toThrow(EnvoyerApiException::class, 'enable push-to-deploy');
});

it('derives the provider from the repository url when the project has none', function (?string $repository, string $expected) {
    Http::fake([
        'envoyer.io/api/projects/42' => Http::response(['project' => array_filter([
            'id' => 42,
            'repository' => $repository,
            'plain_repository' => 'Nettt/example',
            'branch' => 'main',
            'push_to_deploy' => true,
        ])]),
        'envoyer.io/api/projects/42/source' => Http::response([]),
        'envoyer.io/api/projects/42/deployment-hook' => Http::response([]),
    ]);

    $this->service->enablePushToDeploy(42);

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && str_ends_with($request->url(), '/projects/42/source')
        && $request['provider'] === $expected);
})->with([
    'github url' => ['git@github.com:Nettt/example.git', 'github'],
    'bitbucket url' => ['git@bitbucket.org:nettt/example.git', 'bitbucket'],
    'no url keeps the old bitbucket default' => [null, 'bitbucket'],
]);

it('lists the deployments of a project', function () {
    Http::fake([
        'envoyer.io/api/projects/7/deployments' => Http::response(['deployments' => [
            ['id' => 11, 'status' => 'finished'],
            ['id' => 10, 'status' => 'error'],
        ]]),
    ]);

    expect($this->service->listDeployments(7))->toHaveCount(2)
        ->and($this->service->listDeployments(7)[1]['status'])->toBe('error');
});

it('gets a deployment with its processes', function () {
    Http::fake([
        'envoyer.io/api/projects/7/deployments/11' => Http::response(['deployment' => [
            'id' => 11,
            'status' => 'error',
            'processes' => [['name' => 'Bash deploy', 'status' => 'error']],
        ]]),
    ]);

    $deployment = $this->service->getDeployment(7, 11);

    expect($deployment['status'])->toBe('error')
        ->and($deployment['processes'][0]['name'])->toBe('Bash deploy');
});

it('deploys the given branch', function () {
    Http::fake(['envoyer.io/api/projects/7/deployments' => Http::response([])]);

    $this->service->deploy(7, 'master');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request['from'] === 'branch'
        && $request['branch'] === 'master');
});

it('returns the deployment with the highest id as the latest', function () {
    Http::fake([
        'envoyer.io/api/projects/7/deployments' => Http::response(['deployments' => [
            ['id' => 10, 'status' => 'finished'],
            ['id' => 12, 'status' => 'running'],
            ['id' => 11, 'status' => 'error'],
        ]]),
    ]);

    expect($this->service->latestDeployment(7)['id'])->toBe(12);
});

it('has no latest deployment for a new project', function () {
    Http::fake(['envoyer.io/api/projects/7/deployments' => Http::response(['deployments' => []])]);

    expect($this->service->latestDeployment(7))->toBeNull();
});

it('finds the deployment that was started after a previous one', function () {
    Sleep::fake();

    Http::fake([
        'envoyer.io/api/projects/7/deployments' => Http::sequence()
            ->push(['deployments' => [['id' => 10, 'status' => 'error']]])
            ->push(['deployments' => [['id' => 11, 'status' => 'pending'], ['id' => 10, 'status' => 'error']]]),
    ]);

    expect($this->service->findDeploymentStartedAfter(7, 10)['id'])->toBe(11);

    Sleep::assertSleptTimes(1);
});

it('gives up finding a new deployment after the attempts', function () {
    Sleep::fake();

    Http::fake([
        'envoyer.io/api/projects/7/deployments' => Http::response(['deployments' => [['id' => 10, 'status' => 'error']]]),
    ]);

    expect($this->service->findDeploymentStartedAfter(7, 10, attempts: 3))->toBeNull();

    Sleep::assertSleptTimes(2);
});

it('waits until a deployment has finished', function () {
    Sleep::fake();

    Http::fake([
        'envoyer.io/api/projects/7/deployments/11' => Http::sequence()
            ->push(['deployment' => ['id' => 11, 'status' => 'pending']])
            ->push(['deployment' => ['id' => 11, 'status' => 'running']])
            ->push(['deployment' => ['id' => 11, 'status' => 'running']])
            ->push(['deployment' => ['id' => 11, 'status' => 'finished']]),
    ]);

    $seen = [];
    $deployment = $this->service->waitForDeployment(7, 11, timeoutSeconds: 600, intervalSeconds: 10, onPoll: function (array $deployment, int $elapsed) use (&$seen): void {
        $seen[] = "{$elapsed}:{$deployment['status']}";
    });

    expect($deployment['status'])->toBe('finished')
        ->and($seen)->toBe(['0:pending', '10:running', '20:running', '30:finished']);

    Sleep::assertSleptTimes(3);
});

it('stops waiting when a deployment fails', function (string $status) {
    Sleep::fake();

    Http::fake([
        'envoyer.io/api/projects/7/deployments/11' => Http::sequence()
            ->push(['deployment' => ['id' => 11, 'status' => 'running']])
            ->push(['deployment' => ['id' => 11, 'status' => $status]]),
    ]);

    $deployment = $this->service->waitForDeployment(7, 11, timeoutSeconds: 600);

    expect(EnvoyerService::deploymentFailed($deployment))->toBeTrue()
        ->and(EnvoyerService::deploymentFinished($deployment))->toBeFalse();
})->with(['error', 'failed', 'cancelled']);

it('stops waiting at the timeout and returns the last status', function () {
    Sleep::fake();

    Http::fake([
        'envoyer.io/api/projects/7/deployments/11' => Http::response(['deployment' => ['id' => 11, 'status' => 'running']]),
    ]);

    $deployment = $this->service->waitForDeployment(7, 11, timeoutSeconds: 60, intervalSeconds: 10);

    expect($deployment['status'])->toBe('running');

    Sleep::assertSleptTimes(6);
    Http::assertSentCount(7);
});

it('keeps polling through a short Envoyer hiccup', function () {
    Sleep::fake();

    Http::fake([
        'envoyer.io/api/projects/7/deployments/11' => Http::sequence()
            ->push(['message' => 'Server Error'], 500)
            ->push(['message' => 'Too Many Attempts.'], 429)
            ->push(['deployment' => ['id' => 11, 'status' => 'finished']]),
    ]);

    expect($this->service->waitForDeployment(7, 11, timeoutSeconds: 600)['status'])->toBe('finished');
});

it('gives up when Envoyer keeps failing while polling', function () {
    Sleep::fake();

    Http::fake([
        'envoyer.io/api/projects/7/deployments/11' => Http::response(['message' => 'Server Error'], 500),
    ]);

    expect(fn () => $this->service->waitForDeployment(7, 11, timeoutSeconds: 600))
        ->toThrow(EnvoyerApiException::class, 'get deployment');

    Http::assertSentCount(3);
});
