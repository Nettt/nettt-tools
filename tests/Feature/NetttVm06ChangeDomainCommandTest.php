<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;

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

it('has an alias option', function () {
    $definition = Artisan::all()['nettt:vm06-change-domain']->getDefinition();

    expect($definition->hasOption('alias'))->toBeTrue()
        ->and($definition->getOption('alias')->isArray())->toBeTrue();
});

it('refuses a change to the domain the site already runs on', function () {
    Process::fake();

    $this->artisan('nettt:vm06-change-domain', ['old_domain' => 'www.nettt.nl', 'new_domain' => 'nettt.nl'])
        ->expectsOutputToContain('already the canonical domain')
        ->assertFailed();

    Process::assertNothingRan();
});

it('previews the craithlab go-live with www, apex redirect and aliases', function () {
    config()->set('nettt-tools.envoyer.token', null);

    Process::fake([
        '*echo ok*' => Process::result('ok'),
        '*test -d*test.craithlab.com*' => Process::result('EXISTS'),
        '*test -d*' => Process::result('NOT_FOUND'),
        '*ifconfig.me*' => Process::result("SERVER=78.41.77.212\nDOMAIN=78.41.77.212"),
        '*sudo test -f*test.craithlab.com.conf*' => Process::result(file_get_contents(__DIR__.'/../Fixtures/nginx/test.craithlab.com.conf')),
    ]);

    $this->artisan('nettt:vm06-change-domain', [
        'old_domain' => 'test.craithlab.com',
        'new_domain' => 'craithlab.com',
        '--alias' => ['store.craithlab.com', 'qr.craithlab.com'],
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('server_name www.craithlab.com store.craithlab.com qr.craithlab.com;')
        ->expectsOutputToContain("'www.craithlab.com' 'craithlab.com' 'store.craithlab.com' 'qr.craithlab.com'")
        ->assertSuccessful();

    foreach (['www.craithlab.com', 'craithlab.com', 'store.craithlab.com', 'qr.craithlab.com'] as $hostname) {
        Process::assertRan(fn ($process) => str_contains((string) $process->command, 'dig +short')
            && str_contains((string) $process->command, $hostname));
    }
});
