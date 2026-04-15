<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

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
