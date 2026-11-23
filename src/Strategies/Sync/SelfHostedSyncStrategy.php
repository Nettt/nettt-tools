<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Sync;

use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Support\RemoteConnection;
use Nettt\NetttTools\Support\SharedPaths;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\warning;

final class SelfHostedSyncStrategy implements SyncStrategy
{
    private bool $usesSharedLayout = false;

    public function __construct(
        private readonly RemoteConnection $remote,
    ) {}

    /**
     * Only a positive answer is remembered. shared/ appears with the first
     * deployment of a new site, so a "no" from before that deployment must not
     * send later pushes to <site>/public, which the deployment replaces.
     */
    private function usesSharedLayout(): bool
    {
        if ($this->usesSharedLayout) {
            return true;
        }

        $sharedRoot = rtrim($this->remote->getSharedPath(''), '/');

        $result = $this->remote->executeRemoteCommand(
            sprintf('test -d %s', escapeshellarg($sharedRoot))
        );

        return $this->usesSharedLayout = $result->successful();
    }

    private function resolvePersistentRemotePath(string $relativePath): string
    {
        // In Envoyer-style layouts, storage/ lives at the project root (sibling of shared/),
        // not inside shared/. Other persistent paths (content, users, resources/*) go in shared/.
        if (str_starts_with($relativePath, 'storage/')) {
            return $this->remote->getRemotePath($relativePath);
        }

        return $this->usesSharedLayout()
            ? $this->remote->getSharedPath($relativePath)
            : $this->remote->getRemotePath($relativePath);
    }

    private function remoteEnvPath(): string
    {
        return $this->remote->getRemotePath('.env');
    }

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
                'DB_DATABASE=$(grep -oP "^DB_DATABASE=\K.*" %s) && sudo mysqldump $DB_DATABASE --single-transaction --quick > %s',
                escapeshellarg($this->remoteEnvPath()),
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
                'DB_DATABASE=$(grep -oP "^DB_DATABASE=\K.*" %s) && sudo mysql $DB_DATABASE < %s',
                escapeshellarg($this->remoteEnvPath()),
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

    public function localDatabaseExists(): bool
    {
        $dbName = $this->localDatabaseName();

        if ($dbName === '') {
            return false;
        }

        $result = Process::run(sprintf(
            'mysql %s -e %s',
            $this->localMysqlFlags(),
            escapeshellarg(sprintf('USE `%s`', $this->escapeIdentifier($dbName)))
        ));

        return $result->successful();
    }

    public function remoteDatabaseExists(): bool
    {
        $command = sprintf(
            'DB_DATABASE=$(grep -oP "^DB_DATABASE=\K.*" %s) && [ -n "$DB_DATABASE" ] && sudo mysql -e "USE \`$DB_DATABASE\`"',
            escapeshellarg($this->remoteEnvPath())
        );

        return $this->remote->executeRemoteCommand($command)->successful();
    }

    public function missingLocalPaths(ProjectType $type): array
    {
        return $this->filterMissingLocal($this->assetPaths($type));
    }

    public function missingRemotePaths(ProjectType $type): array
    {
        return $type->isStatamic()
            ? $this->filterMissingRemotePersistent($this->assetPaths($type))
            : $this->filterMissingRemoteLaravel($this->assetPaths($type));
    }

    public function missingLocalContentPaths(): array
    {
        return $this->filterMissingLocal(SharedPaths::statamicContent());
    }

    public function missingRemoteContentPaths(): array
    {
        return $this->filterMissingRemotePersistent(SharedPaths::statamicContent());
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<int, string>
     */
    private function filterMissingLocal(array $paths): array
    {
        return array_values(array_filter(
            $paths,
            fn (string $path): bool => ! is_dir(base_path($path)),
        ));
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<int, string>
     */
    private function filterMissingRemotePersistent(array $paths): array
    {
        $missing = [];

        foreach ($paths as $path) {
            $result = $this->remote->executeRemoteCommand(
                sprintf('test -d %s', escapeshellarg($this->resolvePersistentRemotePath($path)))
            );

            if (! $result->successful()) {
                $missing[] = $path;
            }
        }

        return $missing;
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<int, string>
     */
    private function filterMissingRemoteLaravel(array $paths): array
    {
        $missing = [];

        foreach ($paths as $path) {
            $result = $this->remote->executeRemoteCommand(
                sprintf('test -d %s', escapeshellarg($this->remote->getRemotePath($path)))
            );

            if (! $result->successful()) {
                $missing[] = $path;
            }
        }

        return $missing;
    }

    /**
     * Paths covered by the "files" question — Laravel storage, or Statamic assets only.
     *
     * @return array<int, string>
     */
    private function assetPaths(ProjectType $type): array
    {
        return $type->isStatamic()
            ? SharedPaths::statamicAssets()
            : SharedPaths::laravel();
    }

    private function escapeIdentifier(string $identifier): string
    {
        return str_replace('`', '``', $identifier);
    }

    private function pullStatamic(): int
    {
        info('Syncing Statamic assets from production...');

        foreach (SharedPaths::statamicAssets() as $path) {
            if (! $this->syncSharedPath($path)) {
                return 1;
            }
        }

        info('Statamic assets synced successfully.');

        return 0;
    }

    public function pullStatamicContent(): int
    {
        info('Syncing Statamic flat-file content from production...');

        foreach (SharedPaths::statamicContent() as $path) {
            if (! $this->syncSharedPath($path)) {
                return 1;
            }
        }

        info('Statamic flat-file content synced successfully.');

        return 0;
    }

    public function pushStatamicContent(): int
    {
        info('Pushing Statamic flat-file content to production...');

        foreach (SharedPaths::statamicContent() as $path) {
            if (! $this->pushSharedPath($path)) {
                return 1;
            }
        }

        $this->clearRemoteStache();
        $this->clearRemoteStaticCache();

        info('Statamic flat-file content pushed successfully.');

        return 0;
    }

    private function pullLaravel(): int
    {
        info('Syncing Laravel storage from production...');

        foreach (SharedPaths::laravel() as $path) {
            if (! $this->syncStoragePath($path)) {
                return 1;
            }
        }

        info('Laravel content synced successfully.');

        return 0;
    }

    private function pushLaravel(): int
    {
        info('Pushing Laravel assets to production...');

        foreach (SharedPaths::laravel() as $path) {
            if (! $this->pushStoragePath($path)) {
                return 1;
            }
        }

        info('Laravel assets pushed successfully.');

        return 0;
    }

    private function pushStatamic(): int
    {
        info('Pushing Statamic assets to production...');

        foreach (SharedPaths::statamicAssets() as $path) {
            if (! $this->pushSharedPath($path)) {
                return 1;
            }
        }

        $this->clearRemoteStache();
        $this->clearRemoteStaticCache();

        info('Statamic assets pushed successfully.');

        return 0;
    }

    private function syncSharedPath(string $relativePath): bool
    {
        $remotePath = $this->resolvePersistentRemotePath($relativePath);

        return $this->syncPath($relativePath, $remotePath, ensureParent: true);
    }

    private function syncStoragePath(string $relativePath): bool
    {
        $remotePath = $this->remote->getRemotePath($relativePath);

        return $this->syncPath($relativePath, $remotePath, ensureParent: false);
    }

    private function syncPath(string $relativePath, string $remotePath, bool $ensureParent): bool
    {
        $localPath = base_path($relativePath);

        $this->ensureDirectoryExists($ensureParent ? dirname($localPath) : $localPath);

        info(sprintf('Syncing %s...', $relativePath));

        $result = $this->remote->rsyncFromRemote($remotePath, $localPath, onOutput: $this->outputCallback());

        if ($result->successful()) {
            info(sprintf('Synced: %s', $relativePath));

            return true;
        }

        error(sprintf('Failed to sync %s: %s', $relativePath, trim($result->errorOutput()) ?: 'rsync returned non-zero exit code.'));

        return false;
    }

    private function pushSharedPath(string $relativePath): bool
    {
        return $this->pushPath($relativePath, $this->resolvePersistentRemotePath($relativePath));
    }

    private function pushStoragePath(string $relativePath): bool
    {
        return $this->pushPath($relativePath, $this->remote->getRemotePath($relativePath));
    }

    private function pushPath(string $relativePath, string $remotePath): bool
    {
        $localPath = base_path($relativePath);

        if (! is_dir($localPath)) {
            error(sprintf('Local path does not exist: %s', $relativePath));

            return false;
        }

        if (! $this->ensureRemoteDirectory($remotePath, $relativePath)) {
            return false;
        }

        info(sprintf('Pushing %s...', $relativePath));

        $result = $this->remote->rsyncToRemote($localPath, $remotePath, delete: true, onOutput: $this->outputCallback());

        if ($result->successful()) {
            info(sprintf('Pushed: %s', $relativePath));

            return true;
        }

        error(sprintf('Failed to push %s: %s', $relativePath, trim($result->errorOutput()) ?: 'rsync returned non-zero exit code.'));

        return false;
    }

    private function ensureRemoteDirectory(string $remotePath, string $relativePath): bool
    {
        $result = $this->remote->ensureRemoteDirectoryExists($remotePath);

        if ($result->successful()) {
            return true;
        }

        error(sprintf(
            'Failed to create remote directory for %s: %s',
            $relativePath,
            trim($result->errorOutput()) ?: 'mkdir returned non-zero exit code.'
        ));

        return false;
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
