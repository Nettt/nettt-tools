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
    ) {
        parent::__construct(sprintf(
            'Envoyer API error at "%s": HTTP %d — %s',
            $action,
            $statusCode,
            $responseBody,
        ));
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
