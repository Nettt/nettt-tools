<?php

declare(strict_types=1);

use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Services\SyncService;
use Nettt\NetttTools\Strategies\Sync\SelfHostedSyncStrategy;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;

it('can be instantiated via container', function () {
    $service = app(SyncService::class);

    expect($service)->toBeInstanceOf(SyncService::class);
});

it('has pull method', function () {
    expect(method_exists(SyncService::class, 'pull'))->toBeTrue();
});

it('has push method', function () {
    expect(method_exists(SyncService::class, 'push'))->toBeTrue();
});

it('pull method accepts project type', function () {
    $reflection = new ReflectionMethod(SyncService::class, 'pull');
    $parameters = $reflection->getParameters();

    expect($parameters[0]->getName())->toBe('type');
    expect($parameters[0]->getType()->getName())->toBe(ProjectType::class);
});

it('push method accepts project type', function () {
    $reflection = new ReflectionMethod(SyncService::class, 'push');
    $parameters = $reflection->getParameters();

    expect($parameters[0]->getName())->toBe('type');
    expect($parameters[0]->getType()->getName())->toBe(ProjectType::class);
});

it('pull method returns integer', function () {
    $reflection = new ReflectionMethod(SyncService::class, 'pull');
    $returnType = $reflection->getReturnType();

    expect($returnType->getName())->toBe('int');
});

it('push method returns integer', function () {
    $reflection = new ReflectionMethod(SyncService::class, 'push');
    $returnType = $reflection->getReturnType();

    expect($returnType->getName())->toBe('int');
});

it('uses sync strategy via constructor injection', function () {
    $reflection = new ReflectionClass(SyncService::class);
    $constructor = $reflection->getConstructor();
    $parameters = $constructor->getParameters();

    expect($parameters)->toHaveCount(1);
    expect($parameters[0]->getName())->toBe('strategy');
    expect($parameters[0]->getType()->getName())->toBe(SyncStrategy::class);
});

it('self hosted strategy has statamic sync methods', function () {
    $reflection = new ReflectionClass(SelfHostedSyncStrategy::class);

    expect($reflection->hasMethod('pullAssets'))->toBeTrue();
    expect($reflection->hasMethod('pushAssets'))->toBeTrue();
    expect($reflection->hasMethod('createRemoteBackup'))->toBeTrue();
});

it('sync strategy interface has pushDatabase method', function () {
    $reflection = new ReflectionClass(SyncStrategy::class);

    expect($reflection->hasMethod('pushDatabase'))->toBeTrue();
});
