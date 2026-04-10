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
        return $type->isStatamic()
            ? $this->pushStatamic()
            : $this->pushLaravel();
    }

    public function pullDatabase(): int
    {
        $dumpFile = $this->dumpFilePath('dump');
        $localDb = $this->localDatabaseName();

        info('Creating database dump on remote server...');

        $remoteDumpResult = spin(
            callback: fn () => $this->remote->executeLongRunningRemoteCommand(
                sprintf(
                    'DB_DATABASE=$(grep -oP "^DB_DATABASE=\K.*" %s/shared/.env) && sudo mysqldump $DB_DATABASE --single-transaction --quick > %s',
                    $this->remote->getRemotePath(''),
                    $dumpFile
                )
            ),
            message: 'Creating remote database dump...'
        );

        if (! $remoteDumpResult->successful()) {
            $this->cleanupRemoteDumpFile($dumpFile);

            return 1;
        }

        info('Downloading database dump...');

        $downloadResult = spin(
            callback: fn () => $this->remote->scpFromRemote($dumpFile, $dumpFile),
            message: 'Downloading database dump...'
        );

        if (! $downloadResult->successful()) {
            $this->cleanupDumpFile($dumpFile);

            return 1;
        }

        info('Importing database dump locally...');

        $importResult = spin(
            callback: fn () => Process::run(sprintf('mysql %s %s < %s', $this->localMysqlFlags(), escapeshellarg($localDb), escapeshellarg($dumpFile))),
            message: 'Importing database...'
        );

        $this->cleanupDumpFile($dumpFile);

        if ($importResult->successful()) {
            info('Database imported successfully.');

            return 0;
        }

        return 1;
    }

    public function pushDatabase(): int
    {
        $dumpFile = $this->dumpFilePath('push');
        $localDb = $this->localDatabaseName();

        info('Creating local database dump...');

        $dumpResult = spin(
            callback: fn () => Process::run(sprintf(
                'mysqldump %s %s --single-transaction --quick > %s',
                $this->localMysqlFlags(),
                escapeshellarg($localDb),
                escapeshellarg($dumpFile)
            )),
            message: 'Dumping local database...'
        );

        if (! $dumpResult->successful()) {
            warning(sprintf('Failed to dump local database: %s', $dumpResult->errorOutput()));
            @unlink($dumpFile);

            return 1;
        }

        info('Uploading database dump to remote server...');

        $uploadResult = spin(
            callback: fn () => $this->remote->scpToRemote($dumpFile, $dumpFile),
            message: 'Uploading database dump...'
        );

        if (! $uploadResult->successful()) {
            warning(sprintf('Failed to upload database dump: %s', $uploadResult->errorOutput()));
            @unlink($dumpFile);

            return 1;
        }

        info('Importing database on remote server...');

        $importResult = spin(
            callback: fn () => $this->remote->executeLongRunningRemoteCommand(
                sprintf(
                    'DB_DATABASE=$(grep -oP "^DB_DATABASE=\K.*" %s/shared/.env) && sudo mysql $DB_DATABASE < %s',
                    $this->remote->getRemotePath(''),
                    $dumpFile
                )
            ),
            message: 'Importing database on remote server...'
        );

        $this->cleanupDumpFile($dumpFile);

        if ($importResult->successful()) {
            info('Database pushed successfully.');

            return 0;
        }

        warning(sprintf('Failed to import database on remote: %s', $importResult->errorOutput()));

        return 1;
    }

    public function validateConnection(): bool
    {
        if (! $this->remote->hasRsyncInstalled()) {
            return false;
        }

        return $this->hasRemoteRsync();
    }

    public function createRemoteBackup(ProjectType $type): void
    {
        $timestamp = date('Y-m-d_H-i-s');
        $backupName = sprintf('content-backup-%s.tar.gz', $timestamp);

        $paths = $type->isStatamic()
            ? SharedPaths::statamic()
            : SharedPaths::laravel();

        $baseDir = $type->isStatamic()
            ? sprintf('%s/shared', $this->remote->getRemotePath(''))
            : sprintf('%s/current', $this->remote->getRemotePath(''));

        $command = sprintf(
            'cd %s && tar -czf /tmp/%s %s 2>/dev/null || true',
            $baseDir,
            $backupName,
            implode(' ', $paths)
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
        $storagePaths = SharedPaths::statamicStorage();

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

    private function pushLaravel(): int
    {
        $paths = SharedPaths::laravel();

        info('Pushing Laravel assets to production...');

        foreach ($paths as $path) {
            $this->pushStoragePath($path);
        }

        info('Laravel assets pushed successfully.');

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

    private function pushStoragePath(string $relativePath): void
    {
        $localPath = base_path($relativePath);
        $remotePath = $this->remote->getRemotePath($relativePath);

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

    private function localDatabaseName(): string
    {
        return config('database.connections.mysql.database');
    }

    private function localMysqlFlags(): string
    {
        $config = config('database.connections.mysql');

        $flags = sprintf('-u %s', escapeshellarg($config['username'] ?? 'root'));

        if (! empty($config['password'])) {
            $flags .= sprintf(' -p%s', escapeshellarg($config['password']));
        }

        if (! empty($config['unix_socket'])) {
            $flags .= sprintf(' --socket=%s', escapeshellarg($config['unix_socket']));
        } elseif (! empty($config['host'])) {
            $flags .= sprintf(' -h %s', escapeshellarg($config['host']));

            if (! empty($config['port'])) {
                $flags .= sprintf(' -P %s', escapeshellarg((string) $config['port']));
            }
        }

        return $flags;
    }

    private function dumpFilePath(string $prefix): string
    {
        return sprintf('/tmp/%s_%s_%s.sql', $this->remote->getSiteFolder(), $prefix, date('Y-m-d_H-i-s'));
    }

    private function cleanupDumpFile(string $dumpFile): void
    {
        @unlink($dumpFile);
        $this->cleanupRemoteDumpFile($dumpFile);
    }

    private function cleanupRemoteDumpFile(string $dumpFile): void
    {
        $this->remote->executeRemoteCommand(sprintf('rm -f %s', $dumpFile));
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
