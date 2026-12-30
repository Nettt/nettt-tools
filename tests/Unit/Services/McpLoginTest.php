<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;
use Nettt\NetttTools\Services\McpLogin;
use Nettt\NetttTools\Services\McpOAuth;
use Nettt\NetttTools\Support\LoginLock;
use Nettt\NetttTools\Support\McpTokens;
use Nettt\NetttTools\Tests\Support\FakeLogin;
use Nettt\NetttTools\Tests\Support\FakeMcp;

function mcpLogin(): McpLogin
{
    return app(McpLogin::class);
}

function thrownBy(Closure $callback): EnvoyerApiException
{
    try {
        $callback();
    } catch (EnvoyerApiException $e) {
        return $e;
    }

    throw new RuntimeException('Expected an exception.');
}

/**
 * The first token is refused, every other one is accepted.
 */
function refuseToken(string $refused): Closure
{
    return fn (Request $request) => $request->hasHeader('Authorization', "Bearer {$refused}")
        ? Http::response(['error' => 'x'], 401)
        : Http::response(['result' => ['text' => '{"projects":[],"deployment":{"id":1}}', 'is_error' => false]]);
}

it('has no access without a login', function () {
    FakeLogin::start();

    expect(mcpLogin()->accessToken())->toBeNull();
});

it('uses the stored login as long as it is valid', function () {
    $fake = FakeLogin::start()->loggedIn(expiresIn: 61);

    expect(mcpLogin()->accessToken())->toBe('access-1')
        ->and($fake->events)->toBe([]);
});

it('refreshes shortly before the end and stores the new tokens before using them', function () {
    $fake = FakeLogin::start()->loggedIn(expiresIn: 59);

    expect(mcpLogin()->accessToken())->toBe('access-2')
        ->and($fake->events)->toBe(['token refresh_token', 'store access-2'])
        ->and($fake->keychainItem)->toBe((now()->getTimestamp() + 86400).':access-2:refresh-2');

    Http::assertSent(fn (Request $request) => $request->isForm() && $request->data() === [
        'grant_type' => 'refresh_token',
        'client_id' => '5cd54c08-6110-4039-abcd-4d06ed1903b9',
        'refresh_token' => 'refresh-1',
    ]);
});

it('lets a key in the shell go first and never refreshes it', function () {
    $fake = FakeLogin::start()->loggedIn(expiresIn: 10);
    putenv('NETTT_MCP_KEY=nmt_shell');

    expect(mcpLogin()->accessToken())->toBe('nmt_shell')
        ->and($fake->events)->toBe([]);
});

it('refreshes once after a 401 and repeats the call, a write as well', function (Closure $call) {
    $fake = FakeLogin::start()->loggedIn();
    Http::fake(['*/api/v1/tools/*' => refuseToken('access-1')]);

    $call(app(EnvoyerService::class));

    expect($fake->events)->toBe(['token refresh_token', 'store access-2']);
    Http::assertSentCount(3);
})->with([
    'read' => [fn (EnvoyerService $envoyer) => $envoyer->listProjects()],
    'write' => [fn (EnvoyerService $envoyer) => $envoyer->deploy(1)],
]);

it('takes the token another terminal stored in the meantime instead of refreshing again', function () {
    $fake = FakeLogin::start()->loggedIn();
    Http::fake(['*/api/v1/tools/*' => function (Request $request) use ($fake) {
        if ($request->hasHeader('Authorization', 'Bearer access-1')) {
            $fake->keychainItem = '9999999999:access-other:refresh-other';
        }

        return refuseToken('access-1')($request);
    }]);

    app(EnvoyerService::class)->listProjects();

    expect($fake->events)->toBe([]);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer access-other'));
});

it('never refreshes twice for someone who may not use envoyer', function (int $expiresIn, int $calls) {
    config()->set('nettt-tools.envoyer.token', 'old-token');
    $fake = FakeLogin::start()->loggedIn($expiresIn);
    Http::fake(['*/api/v1/tools/*' => Http::response(['error' => 'x'], 401)]);

    $e = thrownBy(fn () => app(EnvoyerService::class)->deploy(1));

    expect($e->needsLogin())->toBeTrue()
        ->and($e->getMessage())->toContain('Log in again with `php artisan nettt:mcp-login`')->not->toContain('access-')->not->toContain('refresh-')
        ->and($fake->events)->toBe(['token refresh_token', 'store access-2']);
    Http::assertSentCount($calls);
})->with([
    'refreshed after the 401' => [86400, 3],
    'refreshed just before the call' => [10, 2],
]);

it('does not send a write again when the answer after the refresh is unclear', function () {
    FakeLogin::start()->loggedIn();
    Http::fake(['*/api/v1/tools/*' => fn (Request $request) => $request->hasHeader('Authorization', 'Bearer access-1')
        ? Http::response([], 401)
        : throw new ConnectionException('cURL error 28')]);

    expect(thrownBy(fn () => app(EnvoyerService::class)->deploy(1))->getMessage())->toContain('Look in Envoyer first');
    Http::assertSentCount(2);
});

it('asks for a new login when the refresh is refused, and keeps the old token out of it', function () {
    config()->set('nettt-tools.envoyer.token', 'old-token');
    $fake = FakeLogin::start()->loggedIn(expiresIn: 10);
    $fake->revokeEverything();

    expect(thrownBy(fn () => app(EnvoyerService::class)->listProjects())->needsLogin())->toBeTrue()
        ->and($fake->events)->toBe(['token refresh_token'])
        ->and(thrownBy(fn () => app(EnvoyerService::class)->usesLegacyToken())->needsLogin())->toBeTrue();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'envoyer.io'));
});

it('reads the keychain once more after a refused refresh', function () {
    $fake = FakeLogin::start()->loggedIn(expiresIn: 10);
    $fake->tokenEndpointAnswers(function () use ($fake) {
        $fake->keychainItem = '9999999999:access-other:refresh-other';

        return Http::response(['error' => 'invalid_grant'], 400);
    });

    expect(mcpLogin()->accessToken())->toBe('access-other');
});

it('keeps the login when the refresh gets no usable answer', function (Closure $answer, string $expected) {
    $fake = FakeLogin::start()->loggedIn(expiresIn: 10)->tokenEndpointAnswers($answer);
    $stored = $fake->keychainItem;
    $e = thrownBy(fn () => mcpLogin()->accessToken());

    expect($e->getMessage())->toContain($expected)->not->toContain('secret')->not->toContain('refresh-1')
        ->and($e->needsLogin())->toBeFalse()
        ->and($fake->keychainItem)->toBe($stored)
        ->and($fake->events)->toHaveCount(1);
})->with([
    'timeout' => [fn () => fn () => throw new ConnectionException('secret'), 'did not answer in time'],
    'server error' => [fn () => fn () => Http::response('secret', 500), 'HTTP 500'],
    'too many attempts' => [fn () => fn () => Http::response([], 429), 'Wait a minute'],
    'wrong client' => [fn () => fn () => Http::response(['error' => 'invalid_client', 'error_description' => 'secret'], 401), 'invalid_client'],
    'no refresh token' => [fn () => fn () => Http::response(['access_token' => 'secret', 'expires_in' => 10]), 'no usable answer'],
    'token that is not one word' => [fn () => fn () => Http::response(['access_token' => "secret\nx", 'refresh_token' => 'b', 'expires_in' => 10]), 'no usable answer'],
]);

it('does not use new tokens it could not store', function () {
    $fake = FakeLogin::start()->loggedIn(expiresIn: 10);
    $fake->keychainWriteExitCode = 36;

    expect(thrownBy(fn () => mcpLogin()->accessToken())->getMessage())->toContain('store your login');
});

it('takes a damaged keychain item for a login that has to be renewed', function () {
    $fake = FakeLogin::start();
    $fake->keychainItem = 'nmt_something';

    $e = thrownBy(fn () => mcpLogin()->accessToken());

    expect($e->needsLogin())->toBeTrue()->and($e->getMessage())->not->toContain('nmt_something');
});

it('waits for the lock of another process and gives up with a clear message', function () {
    $holder = proc_open([PHP_BINARY, '-r', '$h = fopen($argv[1], "c"); flock($h, LOCK_EX); echo "locked"; fgets(STDIN);', $this->loginLockPath], [['pipe', 'r'], ['pipe', 'w']], $pipes);
    fread($pipes[1], 6);

    expect(thrownBy(fn () => (new LoginLock($this->loginLockPath, timeoutSeconds: 0))->run(fn () => true))->getMessage())->toContain('another nettt command');

    fwrite($pipes[0], "\n");
    proc_close($holder);

    expect((new LoginLock($this->loginLockPath, timeoutSeconds: 5))->run(fn () => 'mine'))->toBe('mine');
});

it('keeps tokens out of a dump', function () {
    $tokens = McpTokens::fromString('100:access-1:refresh-1');

    ob_start();
    var_export($tokens->__debugInfo());

    expect(ob_get_clean())->not->toContain('access-1');
});

it('builds the login page address of the contract', function () {
    parse_str((string) parse_url($url = McpOAuth::authorizeUrl('http://127.0.0.1:5000/callback', 'the-state', 'verifier'), PHP_URL_QUERY), $parameters);

    expect($url)->toStartWith('https://mcp.n3ttt.nl/oauth/authorize?')
        ->and($parameters)->toBe([
            'response_type' => 'code',
            'client_id' => '5cd54c08-6110-4039-abcd-4d06ed1903b9',
            'redirect_uri' => 'http://127.0.0.1:5000/callback',
            'scope' => 'envoyer',
            'state' => 'the-state',
            'code_challenge' => 'iMnq5o6zALKXGivsnlom_0F5_WYda32GHkxlV7mq7hQ',
            'code_challenge_method' => 'S256',
        ])
        ->and(McpOAuth::randomValue())->toMatch('/^[A-Za-z0-9_-]{64}$/')->not->toBe(McpOAuth::randomValue());
});

it('shows the sentence of the mcp when tickets cannot be reached', function () {
    FakeMcp::start(['list-projects' => [fn () => Http::response(['error' => 'Tickets is niet bereikbaar.'], 503)]]);
    Process::fake();

    expect(thrownBy(fn () => app(EnvoyerService::class)->listProjects())->getMessage())->toContain('Tickets is niet bereikbaar.');
});
