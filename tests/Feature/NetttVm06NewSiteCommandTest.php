<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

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
