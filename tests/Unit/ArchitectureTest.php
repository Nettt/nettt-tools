<?php

declare(strict_types=1);

arch('enums are enums')
    ->expect('Nettt\NetttTools\Enums')
    ->toBeEnums();

arch('services are classes')
    ->expect('Nettt\NetttTools\Services')
    ->toBeClasses();

arch('commands extend Command')
    ->expect('Nettt\NetttTools\Commands')
    ->toExtend('Illuminate\Console\Command');

arch('services are final')
    ->expect('Nettt\NetttTools\Services')
    ->toBeFinal();

arch('no debugging statements')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('strict types are declared')
    ->expect('Nettt\NetttTools')
    ->toUseStrictTypes();

arch('install strategies implement InstallStrategy')
    ->expect('Nettt\NetttTools\Strategies\Install')
    ->toImplement('Nettt\NetttTools\Strategies\Install\InstallStrategy')
    ->ignoring('Nettt\NetttTools\Strategies\Install\InstallStrategy');

arch('install strategies are final')
    ->expect('Nettt\NetttTools\Strategies\Install')
    ->toBeFinal()
    ->ignoring('Nettt\NetttTools\Strategies\Install\InstallStrategy');

arch('sync strategies implement SyncStrategy')
    ->expect('Nettt\NetttTools\Strategies\Sync')
    ->toImplement('Nettt\NetttTools\Strategies\Sync\SyncStrategy')
    ->ignoring('Nettt\NetttTools\Strategies\Sync\SyncStrategy');

arch('sync strategies are final')
    ->expect('Nettt\NetttTools\Strategies\Sync')
    ->toBeFinal()
    ->ignoring('Nettt\NetttTools\Strategies\Sync\SyncStrategy');

arch('envoyer routes implement EnvoyerRoute')
    ->expect('Nettt\NetttTools\Strategies\Envoyer')
    ->toImplement('Nettt\NetttTools\Strategies\Envoyer\EnvoyerRoute')
    ->ignoring('Nettt\NetttTools\Strategies\Envoyer\EnvoyerRoute');

arch('envoyer routes are final')
    ->expect('Nettt\NetttTools\Strategies\Envoyer')
    ->toBeFinal()
    ->ignoring('Nettt\NetttTools\Strategies\Envoyer\EnvoyerRoute');

arch('support classes are final')
    ->expect('Nettt\NetttTools\Support')
    ->toBeFinal();

arch('exceptions extend RuntimeException or Exception')
    ->expect('Nettt\NetttTools\Exceptions')
    ->toExtend('RuntimeException');

arch('exceptions are final')
    ->expect('Nettt\NetttTools\Exceptions')
    ->toBeFinal();

arch('middleware is final')
    ->expect('Nettt\NetttTools\Http\Middleware')
    ->toBeFinal();
