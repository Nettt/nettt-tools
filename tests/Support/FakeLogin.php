<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Tests\Support;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Support\McpHttp;

/**
 * Stands in for the macOS keychain, the browser and the login server of the MCP.
 * Tokens are numbered: access-1 and refresh-1 come first, a refresh gives the next.
 */
final class FakeLogin
{
    public ?string $keychainItem = null;

    /** @var list<array{command: list<string>, input: ?string}> */
    public array $processes = [];

    /** @var list<string> */
    public array $events = [];

    /** @var array<string, string> */
    public array $authorizeParameters = [];

    /** @var list<string> */
    public array $browserPages = [];

    public int $keychainWriteExitCode = 0;

    public int $issued = 0;

    /** @var array<string, string> access token per refresh token that still works */
    private array $active = [];

    /** @var list<resource> */
    private array $browserConnections = [];

    /** @var (Closure(array<string, string>): list<string>)|null */
    private ?Closure $browser = null;

    private ?Closure $tokenAnswer = null;

    private ?Closure $revokeAnswer = null;

    /**
     * @param  (Closure(string): mixed)|null  $otherProcess  Answers every other command.
     */
    private function __construct(private readonly ?Closure $otherProcess) {}

    /**
     * @param  (Closure(string): mixed)|null  $otherProcess
     */
    public static function start(?Closure $otherProcess = null): self
    {
        $fake = new self($otherProcess);

        Process::fake(['*' => $fake->process(...)]);
        Http::preventStrayRequests();
        Http::fake([
            McpHttp::BASE_URL.'/oauth/token' => $fake->token(...),
            McpHttp::BASE_URL.'/api/v1/connection' => $fake->connection(...),
        ]);

        return $fake;
    }

    public function loggedIn(int $expiresIn = 86400): self
    {
        $tokens = $this->issue();
        $this->keychainItem = implode(':', [now()->getTimestamp() + $expiresIn, $tokens['access_token'], $tokens['refresh_token']]);

        return $this;
    }

    /**
     * What the browser requests on 127.0.0.1, given the parameters of the login page.
     *
     * @param  Closure(array<string, string>): list<string>  $requests
     */
    public function browserSends(Closure $requests): self
    {
        $this->browser = $requests;

        return $this;
    }

    public function browserAgrees(): self
    {
        return $this->browserSends(fn (array $page): array => ["/callback?code=the-code&state={$page['state']}"]);
    }

    public function tokenEndpointAnswers(Closure $answer): self
    {
        $this->tokenAnswer = $answer;

        return $this;
    }

    public function revokeAnswers(Closure $answer): self
    {
        $this->revokeAnswer = $answer;

        return $this;
    }

    public function revokeEverything(): void
    {
        $this->active = [];
    }

    public function knows(string $accessToken): bool
    {
        return in_array($accessToken, $this->active, true);
    }

    /**
     * @return array{token_type: string, expires_in: int, access_token: string, refresh_token: string}
     */
    public function issue(): array
    {
        $number = ++$this->issued;
        $this->active["refresh-{$number}"] = "access-{$number}";

        return ['token_type' => 'Bearer', 'expires_in' => 86400, 'access_token' => "access-{$number}", 'refresh_token' => "refresh-{$number}"];
    }

    public function readBrowserPages(): string
    {
        foreach ($this->browserConnections as $connection) {
            $this->browserPages[] = (string) stream_get_contents($connection);
            fclose($connection);
        }

        $this->browserConnections = [];

        return implode("\n", $this->browserPages);
    }

    private function process(PendingProcess $process): mixed
    {
        $command = (array) $process->command;
        $this->processes[] = ['command' => $command, 'input' => $process->input];

        return match (true) {
            $command[0] === 'open' => $this->open($command[1]),
            $command[0] !== 'security' => $this->otherProcess === null ? Process::result() : ($this->otherProcess)(implode(' ', $command)),
            $command[1] === 'find-generic-password' => $this->keychainItem === null
                ? Process::result(exitCode: 44)
                : Process::result("{$this->keychainItem}\n"),
            $command[1] === 'delete-generic-password' => $this->delete(),
            $command[1] === '-i' => $this->add((string) $process->input),
            default => Process::result(),
        };
    }

    private function open(string $url): mixed
    {
        $this->events[] = 'open';
        parse_str((string) parse_url($url, PHP_URL_QUERY), $this->authorizeParameters);

        if ($this->browser === null) {
            return Process::result(exitCode: 1);
        }

        $address = parse_url($this->authorizeParameters['redirect_uri']);

        foreach (($this->browser)($this->authorizeParameters) as $request) {
            $connection = stream_socket_client("tcp://{$address['host']}:{$address['port']}");
            fwrite($connection, $request === '' ? '' : "GET {$request} HTTP/1.1\r\nHost: {$address['host']}\r\n\r\n");
            $this->browserConnections[] = $connection;
        }

        return Process::result();
    }

    private function add(string $line): mixed
    {
        if ($this->keychainWriteExitCode !== 0) {
            return Process::result(exitCode: $this->keychainWriteExitCode);
        }

        preg_match('/ -w (\S+)\n$/', $line, $matches);
        $this->keychainItem = $matches[1];
        $this->events[] = 'store '.explode(':', $matches[1])[1];

        return Process::result();
    }

    private function delete(): mixed
    {
        $this->events[] = 'delete';
        $this->keychainItem = null;

        return Process::result();
    }

    private function token(Request $request): mixed
    {
        $this->events[] = "token {$request['grant_type']}";

        if ($this->tokenAnswer !== null) {
            return ($this->tokenAnswer)($request);
        }

        if ($request['grant_type'] === 'refresh_token') {
            if (! isset($this->active[$request['refresh_token']])) {
                return Http::response(['error' => 'invalid_grant'], 400);
            }

            unset($this->active[$request['refresh_token']]);
        }

        return Http::response($this->issue());
    }

    private function connection(Request $request): mixed
    {
        $accessToken = substr($request->header('Authorization')[0], strlen('Bearer '));
        $this->events[] = "{$request->method()} {$accessToken}";

        if ($this->revokeAnswer !== null) {
            return ($this->revokeAnswer)($request);
        }

        if (! $this->knows($accessToken)) {
            return Http::response(['error' => 'x'], 401);
        }

        $this->active = array_diff($this->active, [$accessToken]);

        return Http::response(null, 204);
    }
}
