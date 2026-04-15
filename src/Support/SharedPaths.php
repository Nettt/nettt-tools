<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

final class SharedPaths
{
    private const DEFAULT_STATAMIC_CONTENT_PATHS = [
        'content',
        'users',
        'resources/blueprints/forms',
        'resources/forms',
        'resources/users',
        'storage/form_data',
        'storage/forms',
    ];

    private const DEFAULT_STATAMIC_ASSET_PATHS = [
        'public/assets',
    ];

    private const DEFAULT_LARAVEL_PATHS = [
        'storage/app/public',
    ];

    /**
     * Combined Statamic shared paths (content + assets). Used by deployment
     * to create shared/ symlinks.
     *
     * @return array<string>
     */
    public static function statamic(): array
    {
        return array_values(array_unique(array_merge(
            self::statamicContent(),
            self::statamicAssets(),
        )));
    }

    /**
     * Flat-file "content" paths (the Statamic equivalent of a database).
     *
     * @return array<string>
     */
    public static function statamicContent(): array
    {
        return self::resolve('statamic_content_paths', self::DEFAULT_STATAMIC_CONTENT_PATHS);
    }

    /**
     * Asset paths (media under public/assets).
     *
     * @return array<string>
     */
    public static function statamicAssets(): array
    {
        return self::resolve('statamic_asset_paths', self::DEFAULT_STATAMIC_ASSET_PATHS);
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
