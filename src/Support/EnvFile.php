<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

final class EnvFile
{
    public static function has(string $contents, string $key): bool
    {
        return (bool) preg_match(self::pattern($key), $contents);
    }

    /**
     * Replace the first `KEY=...` line, or append it when the key is missing.
     */
    public static function set(string $contents, string $key, string $value): string
    {
        $line = "{$key}={$value}";

        if (self::has($contents, $key)) {
            return (string) preg_replace_callback(self::pattern($key), fn (): string => $line, $contents, 1);
        }

        return rtrim($contents, "\n")."\n{$line}\n";
    }

    private static function pattern(string $key): string
    {
        return '/^'.preg_quote($key, '/').'=.*$/m';
    }
}
