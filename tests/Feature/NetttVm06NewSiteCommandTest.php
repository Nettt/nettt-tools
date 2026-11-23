<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\PendingCommand;
use Nettt\NetttTools\Commands\NetttVm06NewSiteCommand;
use Nettt\NetttTools\Enums\GitProvider;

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
