<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

it('registers the nettt:pull command', function () {
    expect(Artisan::all())->toHaveKey('nettt:pull');
});

it('has a what argument', function () {
    $definition = Artisan::all()['nettt:pull']->getDefinition();

    expect($definition->hasArgument('what'))->toBeTrue();
});

it('defaults the what argument to all', function () {
    $definition = Artisan::all()['nettt:pull']->getDefinition();

    expect($definition->getArgument('what')->getDefault())->toBe('all');
});

it('has a skip-version-check option', function () {
    $definition = Artisan::all()['nettt:pull']->getDefinition();

    expect($definition->hasOption('skip-version-check'))->toBeTrue();
});
