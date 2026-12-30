<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Exceptions;

use RuntimeException;

final class EnvoyerApiException extends RuntimeException
{
    public function __construct(
        string $action,
        private readonly int $statusCode,
        private readonly string $responseBody,
        ?string $message = null,
        private readonly bool $needsLogin = false,
    ) {
        parent::__construct($message ?? sprintf(
            'Envoyer API error at "%s": HTTP %d — %s',
            $action,
            $statusCode,
            $responseBody,
        ));
    }

    /**
     * A failure that already is a sentence for the user.
     */
    public static function withMessage(string $action, string $message, int $statusCode = 0): self
    {
        return new self($action, $statusCode, $message, "Failed to {$action}: {$message}");
    }

    /**
     * Only logging in again helps. Never a reason to use the old token instead.
     */
    public static function loginRequired(string $action, string $reason): self
    {
        $message = "Failed to {$action}: {$reason} Log in again with `php artisan nettt:mcp-login`, or ask an admin whether you may use Envoyer.";

        return new self($action, 401, $reason, $message, needsLogin: true);
    }

    /**
     * A write that got no clear answer may have been carried out.
     */
    public static function unknownOutcome(string $action, string $reason, int $statusCode = 0): self
    {
        return self::withMessage(
            $action,
            "{$reason} It is not certain whether this was carried out. Look in Envoyer first, before you run anything again.",
            $statusCode,
        );
    }

    public function needsLogin(): bool
    {
        return $this->needsLogin;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): string
    {
        return $this->responseBody;
    }
}
