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
        $outputCallback = $this->outputCallback();

        info('Creating database dump on remote server...');

        $remoteDumpResult = $this->remote->executeLongRunningRemoteCommand(
            sprintf(
                'DB_DATABASE=$(grep -oP "^DB_DATABASE=\K.*" %s/shared/.env) && sudo mysqldump $DB_DATABASE --single-transaction --quick > %s',
                $this->remote->getRemotePath(''),
                $dumpFile
            ),
            $outputCallback
        );

        if (! $remoteDumpResult->successful()) {
            $this->cleanupRemoteDumpFile($dumpFile);

            return 1;
        }

        info('Downloading database dump...');

        $downloadResult = $this->remote->scpFromRemote($dumpFile, $dumpFile, $outputCallback);

        if (! $downloadResult->successful()) {
            $this->cleanupDumpFile($dumpFile);

            return 1;
        }

        info('Importing database dump locally...');

        $importResult = Process::run(
            sprintf('mysql %s %s < %s', $this->localMysqlFlags(), escapeshellarg($localDb), escapeshellarg($dumpFile)),
            $outputCallback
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
        $outputCallback = $this->outputCallback();

        info('Creating local database dump...');

        $dumpResult = Process::run(
            sprintf(
                'mysqldump %s %s --single-transaction --quick > %s',
                $this->localMysqlFlags(),
                escapeshellarg($localDb),
                escapeshellarg($dumpFile)
            ),
            $outputCallback
        );

        if (! $dumpResult->successful()) {
            warning(sprintf('Failed to dump local database: %s', $dumpResult->errorOutput()));
            @unlink($dumpFile);

            return 1;
        }

        info('Uploading database dump to remote server...');

        $uploadResult = $this->remote->scpToRemote($dumpFile, $dumpFile, $outputCallback);

        if (! $uploadResult->successful()) {
            warning(sprintf('Failed to upload database dump: %s', $uploadResult->errorOutput()));
            @unlink($dumpFile);

            return 1;
        }

        info('Importing database on remote server...');

        $importResult = $this->remote->executeLongRunningRemoteCommand(
            sprintf(
                'DB_DATABASE=$(grep -oP "^DB_DATABASE=\K.*" %s/shared/.env) && sudo mysql $DB_DATABASE < %s',
                $this->remote->getRemotePath(''),
                $dumpFile
            ),
            $outputCallback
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

        info('Creating remote backup...');

        $result = $this->remote->executeRemoteCommand($command, $this->outputCallback());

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

        info(sprintf('Syncing %s...', $relativePath));

        $result = $this->remote->rsyncFromRemote($remotePath, $localPath, onOutput: $this->outputCallback());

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

        info(sprintf('Pushing %s...', $relativePath));

        $result = $this->remote->rsyncToRemote($localPath, $remotePath, delete: true, onOutput: $this->outputCallback());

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

        info(sprintf('Pushing %s...', $relativePath));

        $result = $this->remote->rsyncToRemote($localPath, $remotePath, delete: true, onOutput: $this->outputCallback());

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

        info('Clearing remote Statamic stache...');

        $result = $this->remote->executeRemoteCommand($command);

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

        info('Clearing remote static cache...');

        $result = $this->remote->executeRemoteCommand($command);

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

    private function outputCallback(): \Closure
    {
        return function (string $type, string $output): void {
            collect(explode("\n", $output))
                ->map(fn (string $line) => trim($line))
                ->filter(fn (string $line) => $line !== '')
                ->each(fn (string $line) => info(sprintf('  %s', $line)));
        };
    }

    private function ensureDirectoryExists(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }
}
