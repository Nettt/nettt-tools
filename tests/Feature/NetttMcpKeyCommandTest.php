<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Tests\Support\FakeMcp;

it('stores the key and tests it without showing it', function () {
    FakeMcp::start(['list-projects' => [['projects' => [['id' => 1], ['id' => 2]]]]]);
    putenv('NETTT_MCP_KEY');
    Process::fake(['*' => Process::result(FakeMcp::KEY)]);

    $this->artisan('nettt:mcp-key')
        ->expectsQuestion('Personal key for the Nettt MCP', FakeMcp::KEY)
        ->expectsOutputToContain('Key stored in the macOS keychain')
        ->expectsOutputToContain('It reaches 2 Envoyer projects')
        ->doesntExpectOutputToContain(FakeMcp::KEY)
        ->assertSuccessful();
});

it('refuses to run without someone at the keyboard', function () {
    Process::fake();

    $this->artisan('nettt:mcp-key', ['--no-interaction' => true])
        ->expectsOutputToContain('Run this command in a terminal')
        ->assertFailed();

    Process::assertNothingRan();
});

it('says when the keychain did not take the key', function () {
    Process::fake(['*' => Process::result(exitCode: 36)]);

    $this->artisan('nettt:mcp-key')
        ->expectsQuestion('Personal key for the Nettt MCP', FakeMcp::KEY)
        ->expectsOutputToContain('could not be stored')
        ->doesntExpectOutputToContain(FakeMcp::KEY)
        ->assertFailed();
});

it('tells how to get a key when there is none', function () {
    Http::preventStrayRequests();
    Process::fake(['*' => Process::result(exitCode: 44)]);

    $this->artisan('nettt:mcp-test')
        ->expectsOutputToContain('No personal key for the Nettt MCP found')
        ->assertFailed();
});

it('reports a refused key and points out the old token', function () {
    config()->set('nettt-tools.envoyer.token', 'old-token');
    FakeMcp::start(['list-projects' => [fn () => Http::response([], 401), ['projects' => []]]]);

    $this->artisan('nettt:mcp-test')
        ->expectsOutputToContain('refuses your personal key')
        ->assertFailed();

    $this->artisan('nettt:mcp-test')
        ->expectsOutputToContain('NETTT_MCP_KEY in your shell')
        ->expectsOutputToContain('ENVOYER_API_TOKEN is no longer used here')
        ->assertSuccessful();
});

it('registers both commands', function () {
    expect(Artisan::all())->toHaveKeys(['nettt:mcp-key', 'nettt:mcp-test']);
});
