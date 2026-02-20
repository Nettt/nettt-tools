<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

it('registers the nettt:start command', function () {
    $commands = Artisan::all();

    expect($commands)->toHaveKey('nettt:start');
});

it('has deploy option', function () {
    $command = Artisan::all()['nettt:start'];
    $definition = $command->getDefinition();

    expect($definition->hasOption('deploy'))->toBeTrue();
});

it('has optimize option', function () {
    $command = Artisan::all()['nettt:start'];
    $definition = $command->getDefinition();

    expect($definition->hasOption('optimize'))->toBeTrue();
});

it('has install-skills option', function () {
    $command = Artisan::all()['nettt:start'];
    $definition = $command->getDefinition();

    expect($definition->hasOption('install-skills'))->toBeTrue();
});
