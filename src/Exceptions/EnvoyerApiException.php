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

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): string
    {
        return $this->responseBody;
    }
}
