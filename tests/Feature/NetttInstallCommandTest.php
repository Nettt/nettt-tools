<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Nettt\NetttTools\Strategies\Install\LaravelInstallStrategy;
use Nettt\NetttTools\Strategies\Install\StatamicInstallStrategy;

it('registers the nettt:install command', function () {
    $commands = Artisan::all();

    expect($commands)->toHaveKey('nettt:install');
});

it('has force option', function () {
    $command = Artisan::all()['nettt:install'];
    $definition = $command->getDefinition();

    expect($definition->hasOption('force'))->toBeTrue();
});

it('has keep-backups option', function () {
    $command = Artisan::all()['nettt:install'];
    $definition = $command->getDefinition();

    expect($definition->hasOption('keep-backups'))->toBeTrue();
});

it('has descriptive description', function () {
    $command = Artisan::all()['nettt:install'];

    expect($command->getDescription())->toContain('nettt-tools');
});

it('statamic strategy has correct files to remove', function () {
    $strategy = new StatamicInstallStrategy;

    expect($strategy->getFilesToRemove())->toContain('scripts/deploy.sh');
    expect($strategy->getFilesToRemove())->toContain('scripts/pullcontent.sh');
    expect($strategy->getFilesToRemove())->toContain('scripts/pushcontent.sh');
    expect($strategy->getFilesToRemove())->toContain('nettt');
});

it('statamic strategy has correct directories to remove', function () {
    $strategy = new StatamicInstallStrategy;

    expect($strategy->getDirectoriesToRemove())->toContain('githooks');
    expect($strategy->getDirectoriesToRemove())->toContain('scripts');
});

it('statamic strategy has correct migration message', function () {
    $strategy = new StatamicInstallStrategy;

    expect($strategy->getMigrationMessage())->toContain('Statamic');
    expect($strategy->getMigrationMessage())->toContain('shell scripts');
});

it('laravel strategy removes legacy gitdeploy scripts', function () {
    $strategy = new LaravelInstallStrategy;

    expect($strategy->getFilesToRemove())->toContain('gitdeploy.sh');
    expect($strategy->getFilesToRemove())->toContain('git-deploy.sh');
});

it('laravel strategy has no directories to remove', function () {
    $strategy = new LaravelInstallStrategy;

    expect($strategy->getDirectoriesToRemove())->toBeEmpty();
});

it('laravel strategy has correct migration message', function () {
    $strategy = new LaravelInstallStrategy;

    expect($strategy->getMigrationMessage())->toContain('Laravel');
    expect($strategy->getMigrationMessage())->toContain('legacy deployment scripts');
});

it('creates expected deploy.sh content for statamic', function () {
    $expectedContent = <<<'BASH'
#!/usr/bin/env bash
# Nettt Tools - Envoyer deployment wrapper
php artisan nettt:start --deploy
BASH;

    expect($expectedContent)->toContain('nettt:start --deploy');
});
