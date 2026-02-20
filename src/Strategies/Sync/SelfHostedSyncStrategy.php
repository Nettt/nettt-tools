<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Sync;

use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Support\RemoteConnection;
use Nettt\NetttTools\Support\SharedPaths;

use function Laravel\Prompts\info;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\warning;

final class SelfHostedSyncStrategy implements SyncStrategy
{
    public function __construct(
        private readonly RemoteConnection $remote,
    ) {}

    public function pullAssets(ProjectType $type): int
    {
        return $type->isStatamic()
            ? $this->pullStatamic()
            : $this->pullLaravel();
    }

    public function pushAssets(ProjectType $type): int
    {
        if (! $type->isStatamic()) {
            return 1;
        }

        return $this->pushStatamic();
    }

    public function pullDatabase(): int
    {
        $timestamp = date('Y-m-d_H-i-s');
        $dumpFile = sprintf('/tmp/%s_dump_%s.sql', $this->remote->getSiteFolder(), $timestamp);

        info('Creating database dump on remote server...');

        $remoteDumpResult = spin(
            callback: fn () => $this->remote->executeRemoteCommand(
                sprintf('cd %s/current && php artisan db:dump --path=%s', $this->remote->getRemotePath(''), $dumpFile)
            ),
            message: 'Creating remote database dump...'
        );

        if (! $remoteDumpResult->successful()) {
            return 1;
        }

        info('Downloading database dump...');

        $downloadResult = spin(
            callback: fn () => $this->remote->rsyncFromRemote($dumpFile, $dumpFile, delete: false),
            message: 'Downloading database dump...'
        );

        if (! $downloadResult->successful()) {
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
        return true;
    }

    public function supportsDatabasePull(): bool
    {
        return true;
    }

    public function supportsRemoteBackup(): bool
    {
        return true;
    }

    public function validateConnection(): bool
    {
        if (! $this->remote->hasRsyncInstalled()) {
            return false;
        }

        return $this->hasRemoteRsync();
    }

    public function createRemoteBackup(): void
    {
        $timestamp = date('Y-m-d_H-i-s');
        $backupName = sprintf('content-backup-%s.tar.gz', $timestamp);
        $sharedPaths = SharedPaths::statamic();

        $command = sprintf(
            'cd %s/shared && tar -czf /tmp/%s %s 2>/dev/null || true',
            $this->remote->getRemotePath(''),
            $backupName,
            implode(' ', $sharedPaths)
        );

        $result = spin(
            callback: fn () => $this->remote->executeRemoteCommand($command),
            message: 'Creating remote backup...'
        );

        if ($result->successful()) {
            info(sprintf('Remote backup created: /tmp/%s', $backupName));
        } else {
            warning('Remote backup creation completed with warnings.');
        }
    }

    private function pullStatamic(): int
    {
        $sharedPaths = SharedPaths::statamic();
        $storagePaths = SharedPaths::storage();

        info('Syncing Statamic content from production...');

        foreach ($sharedPaths as $path) {
            $this->syncSharedPath($path);
        }

        foreach ($storagePaths as $path) {
            $this->syncStoragePath($path);
        }

        info('Statamic content synced successfully.');

        return 0;
    }

    private function pullLaravel(): int
    {
        $paths = SharedPaths::laravel();

        info('Syncing Laravel storage from production...');

        foreach ($paths as $path) {
            $this->syncStoragePath($path);
        }

        info('Laravel content synced successfully.');

        return 0;
    }

    private function pushStatamic(): int
    {
        $sharedPaths = SharedPaths::statamic();

        info('Pushing Statamic content to production...');

        foreach ($sharedPaths as $path) {
            $this->pushSharedPath($path);
        }

        $this->clearRemoteStache();
        $this->clearRemoteStaticCache();

        info('Statamic content pushed successfully.');

        return 0;
    }

    private function syncSharedPath(string $relativePath): void
    {
        $remotePath = $this->remote->getSharedPath($relativePath);

        $this->syncPath($relativePath, $remotePath, ensureParent: true);
    }

    private function syncStoragePath(string $relativePath): void
    {
        $remotePath = $this->remote->getRemotePath($relativePath);

        $this->syncPath($relativePath, $remotePath, ensureParent: false);
    }

    private function syncPath(string $relativePath, string $remotePath, bool $ensureParent): void
    {
        $localPath = base_path($relativePath);

        $this->ensureDirectoryExists($ensureParent ? dirname($localPath) : $localPath);

        $result = spin(
            callback: fn () => $this->remote->rsyncFromRemote($remotePath, $localPath),
            message: sprintf('Syncing %s...', $relativePath)
        );

        if ($result->successful()) {
            info(sprintf('Synced: %s', $relativePath));
        } else {
            warning(sprintf('Failed to sync %s: %s', $relativePath, $result->errorOutput()));
        }
    }

    private function pushSharedPath(string $relativePath): void
    {
        $localPath = base_path($relativePath);
        $remotePath = $this->remote->getSharedPath($relativePath);

        if (! is_dir($localPath)) {
            warning(sprintf('Local path does not exist: %s', $relativePath));

            return;
        }

        $result = spin(
            callback: fn () => $this->remote->rsyncToRemote($localPath, $remotePath, delete: true),
            message: sprintf('Pushing %s...', $relativePath)
        );

        if ($result->successful()) {
            info(sprintf('Pushed: %s', $relativePath));
        } else {
            warning(sprintf('Failed to push %s: %s', $relativePath, $result->errorOutput()));
        }
    }

    private function clearRemoteStache(): void
    {
        $command = sprintf(
            'cd %s/current && php artisan statamic:stache:clear',
            $this->remote->getRemotePath('')
        );

        $result = spin(
            callback: fn () => $this->remote->executeRemoteCommand($command),
            message: 'Clearing remote Statamic stache...'
        );

        if ($result->successful()) {
            info('Remote stache cleared.');
        } else {
            warning('Failed to clear remote stache.');
        }
    }

    private function clearRemoteStaticCache(): void
    {
        $command = sprintf(
            'rm -rf %s/current/public/static/*',
            $this->remote->getRemotePath('')
        );

        $result = spin(
            callback: fn () => $this->remote->executeRemoteCommand($command),
            message: 'Clearing remote static cache...'
        );

        if ($result->successful()) {
            info('Remote static cache cleared.');
        } else {
            warning('Failed to clear remote static cache.');
        }
    }

    private function hasRemoteRsync(): bool
    {
        return spin(
            callback: fn () => $this->remote->hasRemoteRsync(),
            message: 'Checking remote server...'
        );
    }

    private function ensureDirectoryExists(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }
}
