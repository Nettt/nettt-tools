<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;

/**
 * HTTP to the Nettt MCP, apart from the Http facade of the project: that one can
 * carry global options (no certificate check, a proxy) and reports every request
 * and answer to tools such as Telescope, tokens included.
 */
final class McpHttp
{
    /**
     * Hardcoded on purpose: a project must not be able to send the access of
     * this Mac to another address.
     */
    public const BASE_URL = 'https://mcp.n3ttt.nl';

    private const CONNECT_TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly Factory $http,
    ) {}

    public function request(int $timeoutSeconds): PendingRequest
    {
        return $this->http
            ->baseUrl(self::BASE_URL)
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout($timeoutSeconds);
    }
}
