<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;

/**
 * A key for the Nettt MCP in the shell, only for a machine without a browser.
 * The same variable in a project's .env is ignored on purpose.
 */
final class McpKey
{
    public const ENVIRONMENT_VARIABLE = 'NETTT_MCP_KEY';

    private const FORMAT = '/^nmt_[A-Za-z0-9]+$/D';

    /**
     * A malformed value is stopped here: as a header it could end up in the
     * message of an exception.
     */
    public function find(): ?string
    {
        if (! $this->isSet()) {
            return null;
        }

        $key = self::value();

        if (preg_match(self::FORMAT, $key) !== 1) {
            throw EnvoyerApiException::withMessage(
                'read '.self::ENVIRONMENT_VARIABLE,
                'the value in your shell is not a key for the Nettt MCP (it should start with nmt_). Correct it, or remove it and log in with `php artisan nettt:mcp-login`.',
            );
        }

        return $key;
    }

    public function isSet(): bool
    {
        return self::value() !== '' && ! $this->isInProjectEnvironmentFile();
    }

    public function isInProjectEnvironmentFile(): bool
    {
        $path = base_path('.env');

        return File::exists($path)
            && preg_match('/^\s*(?:export\s+)?'.self::ENVIRONMENT_VARIABLE.'\s*=/m', File::get($path)) === 1;
    }

    private static function value(): string
    {
        return trim((string) getenv(self::ENVIRONMENT_VARIABLE));
    }
}
