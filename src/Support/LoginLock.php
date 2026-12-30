<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Closure;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;

/**
 * One lock per user of this Mac around every change of the stored login. The
 * tokens change at every refresh and the old ones stop at once, so two commands
 * must never refresh with the same token.
 */
final class LoginLock
{
    private const RETRY_MICROSECONDS = 100_000;

    /**
     * The system's temporary directory will not do: it can differ per terminal.
     */
    public function __construct(
        private readonly ?string $path = null,
        private readonly int $timeoutSeconds = 120,
    ) {}

    /**
     * The system releases the lock when a command is stopped halfway.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Closure $callback): mixed
    {
        $path = $this->path ?? self::homeDirectory().'/Library/Application Support/nettt-tools/login.lock';
        is_dir(dirname($path)) || @mkdir(dirname($path), 0700, recursive: true);
        $handle = @fopen($path, 'ce');

        if ($handle === false) {
            throw EnvoyerApiException::withMessage('lock your login', "{$path} cannot be written.");
        }

        try {
            $this->acquire($handle);

            return $callback();
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function acquire($handle): void
    {
        $deadline = hrtime(true) + $this->timeoutSeconds * 1_000_000_000;

        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if (hrtime(true) >= $deadline) {
                throw EnvoyerApiException::withMessage('lock your login', 'another nettt command on this Mac keeps it busy. Wait until that one is done and try again.');
            }

            usleep(self::RETRY_MICROSECONDS);
        }
    }

    private static function homeDirectory(): string
    {
        $home = function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? '') : '';

        return $home !== '' ? $home : (string) getenv('HOME');
    }
}
