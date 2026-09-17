<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Nettt\NetttTools\Support\Vm06Hostnames;
use Nettt\NetttTools\Support\Vm06NginxConfig;

function fakeVm06(string $config, string $certificateNames): void
{
    Process::fake([
        '*echo ok*' => Process::result('ok'),
        '*sudo test -f*' => Process::result($config),
        '*openssl x509*' => Process::result("X509v3 Subject Alternative Name: \n    {$certificateNames}\n"),
        '*diff -u*' => Process::result("--- current\n+++ new\n"),
        '*mkdir -p*' => Process::result(''),
        'scp *' => Process::result(''),
        '*replace-nginx-conf.sh*' => Process::result('KLAAR!'),
    ]);
}

function netttOriginalConfig(): string
{
    return file_get_contents(__DIR__.'/../Fixtures/nginx/www.nettt.nl.original.conf');
}

it('registers the command', function () {
    $this->artisan('nettt:vm06-repair-hostnames', ['--help' => true])->assertSuccessful();
});

it('requires either a site or --all', function () {
    Process::fake();

    $this->artisan('nettt:vm06-repair-hostnames')->assertFailed();
    $this->artisan('nettt:vm06-repair-hostnames', ['site' => 'www.nettt.nl', '--all' => true])->assertFailed();

    Process::assertNothingRan();
});

it('shows the change on a dry-run without installing anything', function () {
    fakeVm06(netttOriginalConfig(), 'DNS:nettt.nl, DNS:www.nettt.nl');

    $this->artisan('nettt:vm06-repair-hostnames', ['site' => 'www.nettt.nl', '--dry-run' => true])
        ->expectsOutputToContain('would change')
        ->assertSuccessful();

    Process::assertNotRan(fn (PendingProcess $process) => str_contains((string) $process->command, 'replace-nginx-conf.sh'));
});

it('reports an already compliant site', function () {
    fakeVm06(
        Vm06NginxConfig::rebuild(netttOriginalConfig(), Vm06Hostnames::fromInput('www.nettt.nl')),
        'DNS:nettt.nl, DNS:www.nettt.nl',
    );

    $this->artisan('nettt:vm06-repair-hostnames', ['site' => 'www.nettt.nl', '--dry-run' => true])
        ->expectsOutputToContain('compliant')
        ->assertSuccessful();
});

it('applies and verifies the change', function () {
    Sleep::fake();
    fakeVm06(netttOriginalConfig(), 'DNS:nettt.nl, DNS:www.nettt.nl');
    Http::fake([
        'http://www.nettt.nl/' => Http::response('', 301, ['Location' => 'https://www.nettt.nl/']),
        'https://www.nettt.nl/' => Http::response('ok', 200),
        'http://nettt.nl/' => Http::response('', 301, ['Location' => 'https://www.nettt.nl/']),
        'https://nettt.nl/' => Http::response('', 301, ['Location' => 'https://www.nettt.nl/']),
    ]);

    $this->artisan('nettt:vm06-repair-hostnames', ['site' => 'www.nettt.nl', '--force' => true])
        ->expectsOutputToContain('changed')
        ->assertSuccessful();

    Process::assertRan(fn (PendingProcess $process) => str_contains((string) $process->command, 'replace-nginx-conf.sh')
        && str_contains((string) $process->command, '/home/nettt/tmp/nettt-vm06/www.nettt.nl.conf'));
    Process::assertRan(fn (PendingProcess $process) => str_starts_with((string) $process->command, 'scp ')
        && str_contains((string) $process->command, 'nettt@vm06.nettt.nl:'));
});

it('retries verification while nginx is still reloading', function () {
    Sleep::fake();
    fakeVm06(netttOriginalConfig(), 'DNS:nettt.nl, DNS:www.nettt.nl');
    Http::fakeSequence('http://www.nettt.nl/')
        ->push('old worker', 200)
        ->push('', 301, ['Location' => 'https://www.nettt.nl/']);
    Http::fake([
        'https://www.nettt.nl/' => Http::response('ok', 200),
        'http://nettt.nl/' => Http::response('', 301, ['Location' => 'https://www.nettt.nl/']),
        'https://nettt.nl/' => Http::response('', 301, ['Location' => 'https://www.nettt.nl/']),
    ]);

    $this->artisan('nettt:vm06-repair-hostnames', ['site' => 'www.nettt.nl', '--force' => true])
        ->expectsOutputToContain('All 4 hostname checks passed')
        ->assertSuccessful();

    Sleep::assertSleptTimes(2);
});

it('fails when the live redirect does not match after applying', function () {
    Sleep::fake();
    fakeVm06(netttOriginalConfig(), 'DNS:nettt.nl, DNS:www.nettt.nl');
    Http::fake([
        'https://www.nettt.nl/' => Http::response('ok', 200),
        '*' => Http::response('ok', 200),
    ]);

    $this->artisan('nettt:vm06-repair-hostnames', ['site' => 'www.nettt.nl', '--force' => true])
        ->expectsOutputToContain('verification failed')
        ->assertFailed();
});

it('refuses to apply when the certificate does not cover every hostname', function () {
    fakeVm06(netttOriginalConfig(), 'DNS:www.nettt.nl');

    $this->artisan('nettt:vm06-repair-hostnames', ['site' => 'www.nettt.nl', '--force' => true])
        ->expectsOutputToContain('certificate misses nettt.nl')
        ->assertFailed();

    Process::assertNotRan(fn (PendingProcess $process) => str_contains((string) $process->command, 'replace-nginx-conf.sh'));
});

it('skips a site with unknown hostnames when not interactive', function () {
    fakeVm06(
        file_get_contents(__DIR__.'/../Fixtures/nginx/test.craithlab.com.conf'),
        'DNS:test.craithlab.com, DNS:store.test.craithlab.com, DNS:qr.test.craithlab.com',
    );

    $this->artisan('nettt:vm06-repair-hostnames', ['site' => 'test.craithlab.com', '--dry-run' => true, '--no-interaction' => true])
        ->expectsOutputToContain('--alias=store.test.craithlab.com')
        ->assertSuccessful();
});

it('uses --alias for extra hostnames', function () {
    fakeVm06(
        file_get_contents(__DIR__.'/../Fixtures/nginx/test.craithlab.com.conf'),
        'DNS:test.craithlab.com, DNS:store.test.craithlab.com, DNS:qr.test.craithlab.com',
    );

    $this->artisan('nettt:vm06-repair-hostnames', [
        'site' => 'test.craithlab.com',
        '--alias' => ['store.test.craithlab.com,qr.test.craithlab.com'],
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('Aliases:   store.test.craithlab.com, qr.test.craithlab.com')
        ->assertSuccessful();
});
