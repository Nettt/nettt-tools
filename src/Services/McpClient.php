<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use SensitiveParameter;

/**
 * Calls a tool of the Nettt MCP over REST. A call is never repeated here: after
 * a timeout on a write nobody knows whether it was carried out.
 */
final class McpClient
{
    /**
     * Hardcoded on purpose: a project must not be able to send the personal key
     * to another address.
     */
    public const BASE_URL = 'https://mcp.n3ttt.nl/api/v1/tools';

    private const TIMEOUT_SECONDS = 100;

    private const CONNECT_TIMEOUT_SECONDS = 10;

    public function __construct(
        #[SensitiveParameter] private readonly string $key,
    ) {}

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
            $response = Http::withToken($this->key)
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->withBody(json_encode((object) $arguments, JSON_THROW_ON_ERROR), 'application/json')
                ->post(self::BASE_URL."/{$tool}");
        } catch (ConnectionException) {
            throw $this->noClearAnswer($action, 'The Nettt MCP did not answer in time or could not be reached.', $isWrite);
        }

        $this->refuseClientError($response, $tool, $action);

        $text = $response->json('result.text');
        $isError = $response->json('result.is_error');

        if (! $response->successful() || ! is_string($text) || ! is_bool($isError)) {
            throw $this->noClearAnswer($action, "The Nettt MCP gave no usable answer (HTTP {$response->status()}).", $isWrite, $response->status());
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
     * The MCP rejects these before it does anything, so nothing was carried out.
     */
    private function refuseClientError(Response $response, string $tool, string $action): void
    {
        if (! $response->clientError() || $response->status() === 408) {
            return;
        }

        throw EnvoyerApiException::withMessage($action, match ($response->status()) {
            401 => 'the Nettt MCP refuses your personal key. It is wrong, revoked or expired, or you have no access to Envoyer. Ask an admin for a new key and store it with `php artisan nettt:mcp-key`.',
            404 => "the Nettt MCP does not know {$tool}, or your personal key may not use it. The key needs scope `envoyer`.",
            429 => 'too many attempts with a wrong key. Wait a minute and try again.',
            default => "the Nettt MCP refused the request (HTTP {$response->status()}).",
        }, $response->status());
    }

    private function noClearAnswer(string $action, string $reason, bool $isWrite, int $statusCode = 0): EnvoyerApiException
    {
        return $isWrite
            ? EnvoyerApiException::unknownOutcome($action, $reason, $statusCode)
            : EnvoyerApiException::withMessage($action, "{$reason} Try again later.", $statusCode);
    }
}
