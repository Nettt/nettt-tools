<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Support\McpHttp;
use Nettt\NetttTools\Support\McpKey;
use SensitiveParameter;

/**
 * Calls a tool of the Nettt MCP over REST. A call is only repeated after a 401,
 * once and with a new token: the MCP then refused it before doing anything. After
 * a timeout on a write nobody knows whether it was carried out, so it stops.
 */
final class McpClient
{
    private const TIMEOUT_SECONDS = 100;

    public function __construct(
        private readonly McpHttp $http,
        private readonly McpLogin $login,
    ) {}

    /**
     * Whose access this is, for example "Kevin (Envoyer)".
     */
    public function accountName(): string
    {
        $action = 'check your access';

        try {
            $response = $this->send(static fn (PendingRequest $request): Response => $request->get('/api/v1/me'));
        } catch (ConnectionException) {
            throw $this->noClearAnswer($action, 'The Nettt MCP did not answer in time or could not be reached.', isWrite: false);
        }

        $this->refuseClientError($response, 'api/v1/me', $action);

        $name = $response->json('name');

        return $response->successful() && is_string($name)
            ? trim((string) preg_replace('/[[:cntrl:]]+/', ' ', $name))
            : throw $this->noClearAnswer($action, self::unusableAnswer($response), isWrite: false, statusCode: $response->status());
    }

    public function read(string $tool, #[SensitiveParameter] array $arguments, string $action): array
    {
        return $this->call($tool, $arguments, $action, isWrite: false);
    }

    public function write(string $tool, #[SensitiveParameter] array $arguments, string $action): array
    {
        return $this->call($tool, $arguments, $action, isWrite: true);
    }

    private function call(string $tool, #[SensitiveParameter] array $arguments, string $action, bool $isWrite): array
    {
        try {
            $response = $this->send(static fn (PendingRequest $request): Response => $request
                ->withBody(json_encode((object) $arguments, JSON_THROW_ON_ERROR), 'application/json')
                ->post("/api/v1/tools/{$tool}"));
        } catch (ConnectionException) {
            throw $this->noClearAnswer($action, 'The Nettt MCP did not answer in time or could not be reached.', $isWrite);
        }

        $this->refuseClientError($response, $tool, $action);

        $text = $response->json('result.text');
        $isError = $response->json('result.is_error');

        if (! $response->successful() || ! is_string($text) || ! is_bool($isError)) {
            throw $this->noClearAnswer($action, self::unusableAnswer($response), $isWrite, $response->status());
        }

        if ($isError) {
            throw EnvoyerApiException::withMessage($action, $text, $response->status());
        }

        $answer = json_decode($text, true);

        if (! is_array($answer)) {
            throw $this->noClearAnswer($action, 'The answer of the Nettt MCP is not readable.', $isWrite, $response->status());
        }

        return $answer;
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     */
    private function send(Closure $request): Response
    {
        $accessToken = $this->login->accessToken()
            ?? throw EnvoyerApiException::withMessage('reach Envoyer', EnvoyerService::NO_ACCESS);

        $response = $request($this->http->request(self::TIMEOUT_SECONDS)->withToken($accessToken));

        if ($response->status() !== 401 || $this->login->usesShellKey()) {
            return $response;
        }

        return $request($this->http->request(self::TIMEOUT_SECONDS)->withToken($this->login->replaceRefusedToken($accessToken)));
    }

    /**
     * The MCP rejects these before it does anything, so nothing was carried out.
     */
    private function refuseClientError(Response $response, string $tool, string $action): void
    {
        if (! $response->clientError() || $response->status() === 408) {
            return;
        }

        if ($response->status() === 401 && ! $this->login->usesShellKey()) {
            throw McpLogin::refused();
        }

        throw EnvoyerApiException::withMessage($action, match ($response->status()) {
            401 => 'the Nettt MCP refuses the key in '.McpKey::ENVIRONMENT_VARIABLE.' of your shell. It is wrong, revoked or expired, or its owner may not use Envoyer. Ask an admin for a new key, or remove it from your shell and log in with `php artisan nettt:mcp-login`.',
            404 => "the Nettt MCP does not know {$tool}, or it is not part of Envoyer. Update nettt/nettt-tools.",
            429 => 'too many attempts. Wait a minute and try again.',
            default => "the Nettt MCP refused the request (HTTP {$response->status()}).",
        }, $response->status());
    }

    /**
     * On a 503 the MCP says itself what cannot be reached.
     */
    private static function unusableAnswer(Response $response): string
    {
        $sentence = $response->status() === 503 ? $response->json('error') : null;

        return is_string($sentence) && $sentence !== ''
            ? $sentence
            : "The Nettt MCP gave no usable answer (HTTP {$response->status()}).";
    }

    private function noClearAnswer(string $action, string $reason, bool $isWrite, int $statusCode = 0): EnvoyerApiException
    {
        return $isWrite
            ? EnvoyerApiException::unknownOutcome($action, $reason, $statusCode)
            : EnvoyerApiException::withMessage($action, "{$reason} Try again later.", $statusCode);
    }
}
