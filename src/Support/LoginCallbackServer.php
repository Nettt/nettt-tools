<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Closure;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;

/**
 * Listens on this Mac only for the answer the browser brings back from the login
 * page. Serves several connections at once: a browser also opens connections it
 * never uses.
 */
final class LoginCallbackServer
{
    private const MAX_REQUEST_BYTES = 16_384;

    private const MAX_CONNECTIONS = 32;

    /** @var resource */
    private $socket;

    /** @var array<int, resource> */
    private array $connections = [];

    /** @var array<int, string> */
    private array $received = [];

    public function __construct()
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw EnvoyerApiException::withMessage('log in', 'this Mac allows no connection on 127.0.0.1, which the browser needs to bring back the answer.');
        }

        stream_set_blocking($socket, false);
        $this->socket = $socket;
    }

    public function redirectUri(): string
    {
        return 'http://'.stream_socket_get_name($this->socket, remote: false).'/callback';
    }

    /**
     * The parameters of the first callback with this state, or null after the
     * timeout. Every other request is answered and ignored.
     *
     * @param  Closure(): void  $onForeignCallback
     * @return array<string, string>|null
     */
    public function waitForCallback(string $state, int $timeoutSeconds, Closure $onForeignCallback): ?array
    {
        $deadline = hrtime(true) + $timeoutSeconds * 1_000_000_000;

        while (($microseconds = intdiv($deadline - hrtime(true), 1_000)) > 0) {
            foreach ($this->readableSockets($microseconds) as $socket) {
                $request = $socket === $this->socket ? $this->accept() : $this->receive($socket);

                if ($request === null) {
                    continue;
                }

                $callback = self::parseCallback($request);

                if ($callback === null) {
                    $this->answer($socket, 404, 'Niets te zien', 'Deze pagina hoort bij nettt-tools.');

                    continue;
                }

                if (! hash_equals($state, $callback['state'] ?? '')) {
                    $this->answer($socket, 400, 'Dit hoort niet bij deze login', 'Begin opnieuw met php artisan nettt:mcp-login. Je kunt dit venster sluiten.');
                    $onForeignCallback();

                    continue;
                }

                isset($callback['code'])
                    ? $this->answer($socket, 200, 'Terug naar de terminal', 'Je kunt dit venster sluiten. In de terminal zie je of het inloggen is gelukt.')
                    : $this->answer($socket, 200, 'Niet ingelogd', 'Er is geen toegang gegeven. Je kunt dit venster sluiten.');

                return $callback;
            }
        }

        return null;
    }

    public function close(): void
    {
        foreach ($this->connections as $connection) {
            fclose($connection);
        }

        $this->connections = [];

        if (is_resource($this->socket)) {
            fclose($this->socket);
        }
    }

    /**
     * @return array<int, resource>
     */
    private function readableSockets(int $microseconds): array
    {
        $readable = [$this->socket, ...array_values($this->connections)];
        $write = $except = null;

        $count = @stream_select($readable, $write, $except, intdiv($microseconds, 1_000_000), $microseconds % 1_000_000);

        return $count === false ? [] : $readable;
    }

    private function accept(): null
    {
        $connection = @stream_socket_accept($this->socket, 0);

        if ($connection === false) {
            return null;
        }

        if (count($this->connections) >= self::MAX_CONNECTIONS) {
            $this->disconnect($this->connections[array_key_first($this->connections)]);
        }

        stream_set_blocking($connection, false);
        $this->connections[(int) $connection] = $connection;
        $this->received[(int) $connection] = '';

        return null;
    }

    /**
     * The request line and headers, once they are complete.
     *
     * @param  resource  $connection
     */
    private function receive($connection): ?string
    {
        $chunk = fread($connection, 8_192);

        if ($chunk === false || $chunk === '') {
            if (feof($connection)) {
                $this->disconnect($connection);
            }

            return null;
        }

        $request = $this->received[(int) $connection] .= $chunk;

        if (str_contains($request, "\r\n\r\n")) {
            return $request;
        }

        if (strlen($request) > self::MAX_REQUEST_BYTES) {
            $this->disconnect($connection);
        }

        return null;
    }

    /**
     * @return array<string, string>|null
     */
    private static function parseCallback(string $request): ?array
    {
        if (preg_match('#^GET /callback\?(\S*) HTTP/1\.[01]\r\n#', $request, $matches) !== 1) {
            return null;
        }

        parse_str($matches[1], $parameters);

        return array_filter($parameters, static fn (mixed $value): bool => is_string($value) && $value !== '');
    }

    /**
     * @param  resource  $connection
     */
    private function answer($connection, int $status, string $title, string $text): void
    {
        $page = <<<HTML
            <!DOCTYPE html>
            <html lang="nl">
            <head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{$title}</title></head>
            <body style="font: 18px/1.5 system-ui, sans-serif; max-width: 32rem; margin: 20vh auto; padding: 0 1.5rem">
            <h1 style="font-size: 1.5rem">{$title}</h1>
            <p>{$text}</p>
            </body>
            </html>
            HTML;

        $reason = [200 => 'OK', 400 => 'Bad Request', 404 => 'Not Found'][$status];

        stream_set_blocking($connection, true);
        stream_set_timeout($connection, 2);
        @fwrite($connection, implode("\r\n", [
            "HTTP/1.1 {$status} {$reason}",
            'Content-Type: text/html; charset=utf-8',
            'Content-Length: '.strlen($page),
            "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'",
            'Referrer-Policy: no-referrer',
            'Cache-Control: no-store',
            'Connection: close',
            '',
            $page,
        ]));

        $this->disconnect($connection);
    }

    /**
     * @param  resource  $connection
     */
    private function disconnect($connection): void
    {
        unset($this->connections[(int) $connection], $this->received[(int) $connection]);
        fclose($connection);
    }
}
