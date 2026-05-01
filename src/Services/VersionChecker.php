<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Console\Command;
use Nettt\NetttTools\Support\PackageHelper;

use function Laravel\Prompts\error;
use function Laravel\Prompts\note;

final class VersionChecker
{
    public const PACKAGE = 'nettt/nettt-tools';

    public const PACKAGIST_URL = 'https://repo.packagist.org/p2/nettt/nettt-tools.json';

    public const CACHE_TTL_SECONDS = 3600;

    public function __construct(
        private readonly ?string $cacheDir = null,
    ) {}

    public function guard(Command $command): bool
    {
        $isOutdated = $this->isOutdated();

        if ($isOutdated !== true) {
            return true;
        }

        $installed = $this->getInstalledVersion();
        $latest = $this->getLatestVersion();

        error(sprintf(
            'nettt/nettt-tools is outdated (installed: %s, latest: %s).',
            $installed ?? 'unknown',
            $latest ?? 'unknown',
        ));
        note('Update the package before running this command:');
        $command->line('  composer update nettt/nettt-tools');

        return false;
    }

    public function isOutdated(): ?bool
    {
        $installed = $this->getInstalledVersion();

        if ($installed === null || $this->isDevVersion($installed)) {
            return null;
        }

        $latest = $this->getLatestVersion();

        if ($latest === null) {
            return null;
        }

        return version_compare($installed, $latest, '<');
    }

    public function getInstalledVersion(): ?string
    {
        return PackageHelper::getVersion(self::PACKAGE);
    }

    public function getLatestVersion(): ?string
    {
        $cached = $this->readCache();

        if ($cached !== null) {
            return $cached;
        }

        $latest = $this->fetchLatestVersion();

        if ($latest !== null) {
            $this->writeCache($latest);
        }

        return $latest;
    }

    public function clearCache(): void
    {
        $path = $this->cachePath();

        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function isDevVersion(string $version): bool
    {
        return str_starts_with($version, 'dev-')
            || str_ends_with($version, '-dev')
            || str_contains($version, '9999999');
    }

    public function parseLatestVersion(string $json): ?string
    {
        $data = json_decode($json, true);

        if (! is_array($data)) {
            return null;
        }

        $releases = $data['packages'][self::PACKAGE] ?? null;

        if (! is_array($releases)) {
            return null;
        }

        $highestNormalized = null;
        $highestPretty = null;

        foreach ($releases as $release) {
            $normalized = $release['version_normalized'] ?? null;
            $pretty = $release['version'] ?? null;

            if (! is_string($normalized) || ! is_string($pretty)) {
                continue;
            }

            if (str_contains($normalized, 'dev')) {
                continue;
            }

            if (preg_match('/-(alpha|beta|rc)/i', $pretty) === 1) {
                continue;
            }

            if ($highestNormalized === null || version_compare($normalized, $highestNormalized, '>')) {
                $highestNormalized = $normalized;
                $highestPretty = ltrim($pretty, 'v');
            }
        }

        return $highestPretty;
    }

    private function fetchLatestVersion(): ?string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => 3,
                'ignore_errors' => true,
                'header' => "User-Agent: nettt-tools\r\nAccept: application/json\r\n",
            ],
        ]);

        $body = @file_get_contents(self::PACKAGIST_URL, false, $context);

        if ($body === false) {
            return null;
        }

        return $this->parseLatestVersion($body);
    }

    private function cachePath(): string
    {
        $dir = $this->cacheDir ?? sys_get_temp_dir();

        return rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'nettt-tools-version-check.json';
    }

    private function readCache(): ?string
    {
        $path = $this->cachePath();

        if (! is_file($path)) {
            return null;
        }

        $mtime = @filemtime($path);

        if ($mtime === false || $mtime < time() - self::CACHE_TTL_SECONDS) {
            return null;
        }

        $body = @file_get_contents($path);

        if ($body === false) {
            return null;
        }

        $data = json_decode($body, true);

        if (! is_array($data) || ! isset($data['version']) || ! is_string($data['version'])) {
            return null;
        }

        return $data['version'];
    }

    private function writeCache(string $version): void
    {
        @file_put_contents($this->cachePath(), json_encode([
            'version' => $version,
            'cached_at' => time(),
        ]));
    }
}
