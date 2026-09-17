<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;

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
