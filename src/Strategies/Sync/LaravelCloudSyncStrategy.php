<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Sync;

use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Support\CloudBucketConnection;
use Nettt\NetttTools\Support\CloudDatabaseConnection;
use Nettt\NetttTools\Support\SharedPaths;

use function Laravel\Prompts\info;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\warning;

final class LaravelCloudSyncStrategy implements SyncStrategy
{
    public function __construct(
        private readonly CloudBucketConnection $bucket,
        private readonly CloudDatabaseConnection $database,
    ) {}

    public function pullAssets(ProjectType $type): int
    {
        $paths = $this->getAssetPaths($type);

        info('Syncing assets from Laravel Cloud bucket...');

        foreach ($paths as $path) {
            $this->syncFromBucket($path);
        }

        info('Assets synced successfully from Laravel Cloud.');

        return 0;
    }

    public function pushAssets(ProjectType $type): int
    {
        $paths = $this->getAssetPaths($type);

        info('Pushing assets to Laravel Cloud bucket...');

        foreach ($paths as $path) {
            $this->syncToBucket($path);
        }

        info('Assets pushed successfully to Laravel Cloud.');

        return 0;
    }

    public function pullDatabase(): int
    {
        info('Creating database dump from Laravel Cloud...');

        $timestamp = date('Y-m-d_H-i-s');
        $dumpFile = sprintf('/tmp/laravel_cloud_dump_%s.sql', $timestamp);

        $result = spin(
            callback: fn () => $this->database->dumpToFile($dumpFile),
            message: 'Dumping remote database...'
        );

        if (! $result) {
            return 1;
        }

        info('Importing database dump locally...');

        $importResult = spin(
            callback: fn () => Process::run(sprintf('php artisan db:import %s', $dumpFile)),
            message: 'Importing database...'
        );

        if ($importResult->successful()) {
            info('Database imported successfully.');
            @unlink($dumpFile);

            return 0;
        }

        return 1;
    }

    public function supportsAssetPush(): bool
    {
        return $this->bucket->isConfigured();
    }

    public function supportsDatabasePull(): bool
    {
        return $this->database->isConfigured();
    }

    public function supportsRemoteBackup(): bool
    {
        return false;
    }

    public function createRemoteBackup(): void {}

    public function validateConnection(): bool
    {
        if ($this->bucket->isConfigured() && ! $this->bucket->testConnection()) {
            return false;
        }

        if ($this->database->isConfigured() && ! $this->database->testConnection()) {
            return false;
        }

        return $this->bucket->isConfigured() || $this->database->isConfigured();
    }

    /**
     * @return array<string>
     */
    private function getAssetPaths(ProjectType $type): array
    {
        if ($type->isStatamic()) {
            return array_merge(SharedPaths::statamic(), SharedPaths::storage());
        }

        return SharedPaths::laravel();
    }

    private function syncFromBucket(string $relativePath): void
    {
        $localPath = base_path($relativePath);

        $this->ensureDirectoryExists(dirname($localPath));

        $result = spin(
            callback: fn () => $this->bucket->syncFromBucket($relativePath, $localPath),
            message: sprintf('Syncing %s...', $relativePath)
        );

        if ($result) {
            info(sprintf('Synced: %s', $relativePath));
        } else {
            warning(sprintf('Failed to sync %s', $relativePath));
        }
    }

    private function syncToBucket(string $relativePath): void
    {
        $localPath = base_path($relativePath);

        if (! is_dir($localPath)) {
            warning(sprintf('Local path does not exist: %s', $relativePath));

            return;
        }

        $result = spin(
            callback: fn () => $this->bucket->syncToBucket($localPath, $relativePath),
            message: sprintf('Pushing %s...', $relativePath)
        );

        if ($result) {
            info(sprintf('Pushed: %s', $relativePath));
        } else {
            warning(sprintf('Failed to push %s', $relativePath));
        }
    }

    private function ensureDirectoryExists(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }
}
