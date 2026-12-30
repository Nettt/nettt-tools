<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Support\Facades\Date;
use SensitiveParameter;

/**
 * The access of this Mac to the Nettt MCP, as it is kept in the keychain.
 */
final class McpTokens
{
    private const TOKEN = '[A-Za-z0-9\-._~+\/]+=*';

    private const REFRESH_MARGIN_SECONDS = 60;

    private function __construct(
        #[SensitiveParameter] public readonly string $accessToken,
        #[SensitiveParameter] public readonly string $refreshToken,
        private readonly int $expiresAt,
    ) {}

    /**
     * Null when the answer of the token endpoint is not usable.
     */
    public static function fromResponse(#[SensitiveParameter] mixed $answer, int $requestedAt): ?self
    {
        $accessToken = $answer['access_token'] ?? null;
        $refreshToken = $answer['refresh_token'] ?? null;
        $expiresIn = $answer['expires_in'] ?? null;

        if (! is_string($accessToken) || ! is_string($refreshToken) || ! is_int($expiresIn)) {
            return null;
        }

        return self::fromString(implode(':', [$requestedAt + $expiresIn, $accessToken, $refreshToken]));
    }

    public static function fromString(#[SensitiveParameter] string $value): ?self
    {
        return preg_match('/^(\d{1,12}):('.self::TOKEN.'):('.self::TOKEN.')$/D', $value, $parts) === 1
            ? new self($parts[2], $parts[3], (int) $parts[1])
            : null;
    }

    public function toString(): string
    {
        return "{$this->expiresAt}:{$this->accessToken}:{$this->refreshToken}";
    }

    public function needsRefresh(): bool
    {
        return $this->expiresAt - Date::now()->getTimestamp() < self::REFRESH_MARGIN_SECONDS;
    }

    /**
     * Keeps the tokens out of a dump.
     */
    public function __debugInfo(): array
    {
        return ['expiresAt' => $this->expiresAt];
    }
}
