<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

final class SharedPaths
{
    private const DEFAULT_STATAMIC_PATHS = [
        'content',
        'public/assets',
        'resources/blueprints/forms',
        'resources/forms',
        'resources/users',
        'users',
    ];

    private const DEFAULT_STATAMIC_STORAGE_PATHS = [
        'storage/form_data',
        'storage/forms',
    ];

    private const DEFAULT_LARAVEL_PATHS = [
        'storage/app/public',
    ];

    /**
     * @return array<string>
     */
    public static function statamic(): array
    {
        return self::resolve('statamic_paths', self::DEFAULT_STATAMIC_PATHS);
    }

    /**
     * @return array<string>
     */
    public static function statamicStorage(): array
    {
        return self::resolve('statamic_storage_paths', self::DEFAULT_STATAMIC_STORAGE_PATHS);
    }

    /**
     * @return array<string>
     */
    public static function laravel(): array
    {
        return self::resolve('laravel_paths', self::DEFAULT_LARAVEL_PATHS);
    }

    /**
     * @param  array<string>  $defaults
     * @return array<string>
     */
    private static function resolve(string $key, array $defaults): array
    {
        $configured = config("nettt-tools.shared.{$key}", []);

        return array_values(array_unique(array_merge($defaults, $configured)));
    }
}
