<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Services\McpLogin;
use Nettt\NetttTools\Tests\Support\FakeLogin;
use Nettt\NetttTools\Tests\Support\FakeMcp;

it('registers the commands and no longer the one for a pasted key', function () {
    expect(Artisan::all())->toHaveKeys(['nettt:mcp-login', 'nettt:mcp-logout', 'nettt:mcp-test'])
        ->not->toHaveKey('nettt:mcp-key');
});

it('logs in through the browser and says for whom', function () {
    $fake = FakeLogin::start()->browserAgrees();
    FakeMcp::startWithoutKey(['list-projects' => [['projects' => [['id' => 1], ['id' => 2]]]]]);

    $this->artisan('nettt:mcp-login')
        ->expectsOutputToContain('Your browser opens')
        ->expectsOutputToContain('You are logged in')
        ->expectsOutputToContain('knows you as Kevin (Envoyer) (login of this Mac). You reach 2 Envoyer projects')
        ->doesntExpectOutputToContain('access-1')
        ->doesntExpectOutputToContain('the-code')
        ->assertSuccessful();

    $page = $fake->authorizeParameters;

    expect($fake->events)->toBe(['open', 'token authorization_code', 'store access-1'])
        ->and($page['state'])->toHaveLength(64)
        ->and($fake->readBrowserPages())->toContain('Je kunt dit venster sluiten');

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/oauth/token')
        && $request['code'] === 'the-code'
        && $request['redirect_uri'] === $page['redirect_uri']
        && rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=') === $page['code_challenge']);

    foreach ($fake->processes as $process) {
        expect(implode(' ', $process['command']))->not->toContain('access-1')->not->toContain('refresh-1');
    }
});

it('ends with a clear message and stores nothing', function (?string $callback, string $expected) {
    app()->when(McpLogin::class)->needs('$browserTimeoutSeconds')->give(1);
    $fake = FakeLogin::start()->browserSends(
        fn (array $page): array => $callback === null ? [] : [str_replace('{state}', $page['state'], $callback)],
    );

    $this->artisan('nettt:mcp-login')->expectsOutputToContain($expected)->assertFailed();

    expect($fake->keychainItem)->toBeNull()->and($fake->events)->toBe(['open']);
})->with([
    'cancelled or no envoyer' => ['/callback?error=access_denied&state={state}', 'your account may not use Envoyer'],
    'other error' => ['/callback?error=server_error&state={state}', 'reported an error'],
    'time-out' => [null, 'not completed in time'],
    'wrong state' => ['/callback?code=evil&state=wrong', 'does not belong to this login'],
]);

it('waits for the right answer after a wrong one', function () {
    FakeLogin::start()->browserSends(fn (array $page): array => ['/callback?code=evil&state=wrong', "/callback?code=the-code&state={$page['state']}"]);
    FakeMcp::startWithoutKey(['list-projects' => [['projects' => []]]]);

    $this->artisan('nettt:mcp-login')->assertSuccessful();

    Http::assertNotSent(fn (Request $request) => str_contains($request->body(), 'evil'));
});

it('stops without a browser', function () {
    $fake = FakeLogin::start();

    $this->artisan('nettt:mcp-login')->expectsOutputToContain('no browser could be opened')->assertFailed();

    expect($fake->events)->toBe(['open']);
});

it('stops before the browser on a machine without a keychain, with a locked one, or with a key in the shell', function (int $keychainExitCode, string $shellKey, string $expected) {
    Process::fake(['*' => Process::result(exitCode: $keychainExitCode)]);
    putenv("NETTT_MCP_KEY={$shellKey}");

    $this->artisan('nettt:mcp-login')->expectsOutputToContain($expected)->assertFailed();

    Process::assertDidntRun(fn ($process) => ((array) $process->command)[0] === 'open');
})->with([
    'no keychain' => [127, '', 'has no macOS keychain'],
    'locked' => [36, '', 'Unlock the keychain'],
    'shell key' => [0, 'nmt_shell', 'is set in your shell'],
]);

it('says so when the code is refused', function () {
    $fake = FakeLogin::start()->browserAgrees()->tokenEndpointAnswers(fn () => Http::response(['error' => 'invalid_grant'], 400));

    $this->artisan('nettt:mcp-login')->expectsOutputToContain('Log in again')->assertFailed();

    expect($fake->keychainItem)->toBeNull();
});

it('gives the access back when it cannot be stored', function () {
    $fake = FakeLogin::start()->browserAgrees();
    $fake->keychainWriteExitCode = 36;

    $this->artisan('nettt:mcp-login')->expectsOutputToContain('Unlock the keychain')->assertFailed();

    expect($fake->events)->toBe(['open', 'token authorization_code', 'DELETE access-1']);
});

it('ends the earlier login of this mac only after the new one is stored', function () {
    $fake = FakeLogin::start()->browserAgrees()->loggedIn();
    FakeMcp::startWithoutKey(['list-projects' => [['projects' => []]]]);

    $this->artisan('nettt:mcp-login')->doesntExpectOutputToContain('could not be ended')->assertSuccessful();

    expect($fake->events)->toBe(['open', 'token authorization_code', 'store access-2', 'DELETE access-1'])
        ->and($fake->knows('access-1'))->toBeFalse()
        ->and($fake->knows('access-2'))->toBeTrue();
});

it('keeps the working login when a new one is cancelled', function () {
    $fake = FakeLogin::start()->loggedIn()->browserSends(fn (array $page) => ["/callback?error=access_denied&state={$page['state']}"]);
    $stored = $fake->keychainItem;

    $this->artisan('nettt:mcp-login')->assertFailed();

    expect($fake->keychainItem)->toBe($stored)->and($fake->knows('access-1'))->toBeTrue();
});

it('goes on with a notice when the earlier login could not be ended', function () {
    $fake = FakeLogin::start()->browserAgrees()->loggedIn()->revokeAnswers(fn () => Http::response([], 500));
    FakeMcp::startWithoutKey(['list-projects' => [['projects' => []]]]);

    $this->artisan('nettt:mcp-login')->expectsOutputToContain('could not be ended')->assertSuccessful();

    expect($fake->keychainItem)->toContain('access-2');
});

it('logs out at the mcp and in the keychain', function () {
    $fake = FakeLogin::start()->loggedIn();

    $this->artisan('nettt:mcp-logout')->expectsOutputToContain('You are logged out')->assertSuccessful();

    expect($fake->events)->toBe(['DELETE access-1', 'delete'])->and($fake->keychainItem)->toBeNull();
});

it('refreshes an expired login first, so its refresh token stops as well', function () {
    $fake = FakeLogin::start()->loggedIn(expiresIn: -100);

    $this->artisan('nettt:mcp-logout')->assertSuccessful();

    expect($fake->events)->toBe(['token refresh_token', 'store access-2', 'DELETE access-2', 'delete'])
        ->and($fake->knows('access-2'))->toBeFalse();
});

it('cleans up when the mcp no longer knows the login or the item is damaged', function (?string $item, int $expiresIn) {
    $fake = FakeLogin::start()->loggedIn($expiresIn);
    $fake->revokeEverything();
    $fake->keychainItem = $item ?? $fake->keychainItem;

    $this->artisan('nettt:mcp-logout')->expectsOutputToContain('no longer knew this login')->assertSuccessful();

    expect($fake->keychainItem)->toBeNull();
})->with([
    'revoked' => [null, 86400],
    'expired' => [null, -100],
    'damaged' => ['something else', 86400],
]);

it('keeps the login when it could not be ended, so it can be ended later', function () {
    $fake = FakeLogin::start()->loggedIn()->revokeAnswers(fn () => Http::response(['error' => 'Tickets is niet bereikbaar.'], 503));

    $this->artisan('nettt:mcp-logout')
        ->expectsOutputToContain('Tickets is niet bereikbaar.')
        ->expectsOutputToContain('You are not logged out')
        ->assertFailed();

    expect($fake->keychainItem)->not->toBeNull();
});

it('has nothing to log out of without a login, and points out a key in the shell', function () {
    $fake = FakeLogin::start();
    putenv('NETTT_MCP_KEY=nmt_shell');

    $this->artisan('nettt:mcp-logout')
        ->expectsOutputToContain('was not logged in')
        ->expectsOutputToContain('NETTT_MCP_KEY is still set in your shell')
        ->assertSuccessful();

    expect($fake->events)->toBe([]);
});

it('tells how to log in when testing without a login', function () {
    FakeLogin::start();

    $this->artisan('nettt:mcp-test')->expectsOutputToContain('php artisan nettt:mcp-login')->assertFailed();
});

it('tests a key from the shell and points out the old token', function () {
    config()->set('nettt-tools.envoyer.token', 'old-token');
    FakeMcp::start(['list-projects' => [fn () => Http::response([], 401), ['projects' => []]]]);

    $this->artisan('nettt:mcp-test')
        ->expectsOutputToContain('refuses the key in NETTT_MCP_KEY')
        ->doesntExpectOutputToContain(FakeMcp::KEY)
        ->assertFailed();

    $this->artisan('nettt:mcp-test')
        ->expectsOutputToContain('NETTT_MCP_KEY in your shell')
        ->expectsOutputToContain('ENVOYER_API_TOKEN is no longer used here')
        ->assertSuccessful();
});
