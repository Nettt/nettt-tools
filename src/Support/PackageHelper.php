<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Composer\InstalledVersions;

final class PackageHelper
{
    public static function isInstalled(string $package): bool
    {
        if (! class_exists(InstalledVersions::class)) {
            return false;
        }

        try {
            return InstalledVersions::isInstalled($package);
        } catch (\OutOfBoundsException) {
            return false;
        }
    }

    public static function getVersion(string $package): ?string
    {
        if (! class_exists(InstalledVersions::class)) {
            return null;
        }

        try {
            $version = InstalledVersions::getVersion($package);

            return $version ? ltrim($version, 'v') : null;
        } catch (\OutOfBoundsException) {
            return null;
        }
    }
}
