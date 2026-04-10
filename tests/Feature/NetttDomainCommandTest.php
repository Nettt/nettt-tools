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
