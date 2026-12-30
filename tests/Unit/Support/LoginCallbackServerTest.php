<?php

declare(strict_types=1);

use Nettt\NetttTools\Support\LoginCallbackServer;

beforeEach(function () {
    $this->server = new LoginCallbackServer;
    $this->port = (int) parse_url($this->server->redirectUri(), PHP_URL_PORT);
    $this->foreign = 0;
    $this->wait = fn (int $seconds = 1): ?array => $this->server->waitForCallback('the-state', $seconds, function (): void {
        $this->foreign++;
    });
    $this->send = function (string $request) {
        $connection = stream_socket_client("tcp://127.0.0.1:{$this->port}");
        fwrite($connection, $request);

        return $connection;
    };
});

afterEach(fn () => $this->server->close());

it('listens on 127.0.0.1 only, on a free port', function () {
    $other = new LoginCallbackServer;

    expect($this->server->redirectUri())->toMatch('#^http://127\.0\.0\.1:\d+/callback$#')->not->toBe($other->redirectUri());

    $other->close();
});

it('returns the parameters and tells the person to close the window', function () {
    $connection = ($this->send)("GET /callback?code=abc%2F1&state=the-state HTTP/1.1\r\nHost: x\r\n\r\n");

    expect(($this->wait)())->toBe(['code' => 'abc/1', 'state' => 'the-state'])
        ->and(stream_get_contents($connection))
        ->toContain('200 OK')->toContain('Je kunt dit venster sluiten')->toContain('no-store')
        ->not->toContain('abc');
});

it('ignores everything that is not the answer to this login', function (string $request, int $foreign, string $answer) {
    $connection = ($this->send)($request);
    ($this->send)("GET /callback?error=access_denied&state=the-state HTTP/1.1\r\n\r\n");

    expect(($this->wait)())->toBe(['error' => 'access_denied', 'state' => 'the-state'])
        ->and($this->foreign)->toBe($foreign);

    stream_set_blocking($connection, $answer !== '');
    stream_set_timeout($connection, 2);
    expect((string) stream_get_contents($connection))->toContain($answer);
})->with([
    'wrong state' => ["GET /callback?code=evil&state=other HTTP/1.1\r\n\r\n", 1, '400 Bad Request'],
    'no state' => ["GET /callback?code=evil HTTP/1.1\r\n\r\n", 1, '400 Bad Request'],
    'state as a list' => ["GET /callback?code=evil&state[]=the-state HTTP/1.1\r\n\r\n", 1, '400 Bad Request'],
    'favicon' => ["GET /favicon.ico HTTP/1.1\r\n\r\n", 0, '404 Not Found'],
    'post' => ["POST /callback?code=evil&state=the-state HTTP/1.1\r\n\r\n", 0, '404 Not Found'],
    'connection that stays silent' => ['', 0, ''],
    'half a request' => ['GET /callb', 0, ''],
    'endless request' => [str_repeat('a', 40_000), 0, ''],
]);

it('stops waiting after the timeout', function () {
    $startedAt = hrtime(true);

    expect(($this->wait)())->toBeNull()
        ->and((hrtime(true) - $startedAt) / 1e9)->toBeGreaterThan(0.9)->toBeLessThan(3);
});

it('closes the port', function () {
    $this->server->close();

    expect(@stream_socket_client("tcp://127.0.0.1:{$this->port}", $code, $message, 1))->toBeFalse();
});
