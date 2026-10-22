<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Contracts\Config\Repository;

/**
 * The Stache caches absolute file paths under release-independent keys. On vm06 every release shares one storage/
 * directory, so the release that is still live and the release being warmed overwrote each other's paths, and the
 * Stache watcher then dropped every item for a request ("Navigation [x] not found"). A Stache inside the release
 * directory is warmed before activation, switches atomically with the current symlink and is purged with the release.
 */
final class ReleaseStacheCache
{
    public const STORE = 'nettt-release-stache';

    public const RELATIVE_PATH = 'bootstrap/cache/stache';

    public static function configure(Repository $config, string $basePath, bool $statamicIsInstalled): void
    {
        if (! self::shouldConfigure($config, $basePath, $statamicIsInstalled)) {
            return;
        }

        $config->set('cache.stores.'.self::STORE, [
            'driver' => 'file',
            'path' => self::directory($basePath),
        ]);

        $config->set('statamic.stache.cache_store', self::STORE);
    }

    public static function directory(string $basePath): string
    {
        return rtrim($basePath, '/').'/'.self::RELATIVE_PATH;
    }

    public static function isEnvoyerRelease(string $basePath): bool
    {
        $releaseDirectory = rtrim($basePath, '/');

        return basename(dirname($releaseDirectory)) === 'releases'
            && ctype_digit(basename($releaseDirectory));
    }

    private static function shouldConfigure(Repository $config, string $basePath, bool $statamicIsInstalled): bool
    {
        if (! $statamicIsInstalled) {
            return false;
        }

        if (! filter_var($config->get('nettt-tools.deployment.per_release_stache', true), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        if ($config->get('statamic.stache.cache_store') !== null) {
            return false;
        }

        return self::isEnvoyerRelease($basePath);
    }
}
