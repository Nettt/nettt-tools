<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Strategies\Sync;

use Closure;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Support\InterruptGuard;
use Nettt\NetttTools\Support\RemoteConnection;
use Nettt\NetttTools\Support\SharedPaths;
use RuntimeException;
use Throwable;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\warning;

final class SelfHostedSyncStrategy implements SyncStrategy
{
    /** A database transfer stops when no data arrived for this many seconds. */
    private const TRANSFER_IDLE_TIMEOUT = 300;

    private const PROGRESS_STEP_BYTES = 50 * 1024 * 1024;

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
        $localDb = $this->localDatabaseName();
        $outputCallback = $this->outputCallback();
        $dumpFile = $this->localDumpFile('pull');

        try {
            return InterruptGuard::run(function () use ($localDb, $outputCallback, $dumpFile): int {
                info('Downloading compressed database dump from the remote server...');

                // The dump streams straight into the local file, so nothing is
                // ever written to the server's disk. When the transfer breaks,
                // mysqldump and gzip on the server stop on the closed pipe.
                $download = $this->remote->streamFromRemote(
                    sprintf(
                        'set -o pipefail; %s && sudo mysqldump "$DB_DATABASE" --single-transaction --quick | gzip -1',
                        $this->remoteDatabaseNameAssignment(),
                    ),
                    $dumpFile,
                    self::TRANSFER_IDLE_TIMEOUT,
                    $this->downloadProgressCallback(),
                    $outputCallback,
                );

                if (! $download->successful()) {
                    error(sprintf(
                        'Failed to download the database dump: %s',
                        trim($download->errorOutput()) ?: 'ssh returned a non-zero exit code.',
                    ));

                    return 1;
                }

                if (! $this->verifyDump($dumpFile)) {
                    return 1;
                }

                info('Importing database dump locally...');

                $import = Process::forever()->run(
                    sprintf(
                        'set -o pipefail; gzip -dc %s | mysql %s %s',
                        escapeshellarg($dumpFile),
                        $this->localMysqlFlags(),
                        escapeshellarg($localDb),
                    ),
                    $outputCallback,
                );

                if (! $import->successful()) {
                    error(sprintf('Failed to import the database dump: %s', trim($import->errorOutput()) ?: 'mysql returned a non-zero exit code.'));

                    return 1;
                }

                info('Database imported successfully.');

                return 0;
            });
        } catch (Throwable $exception) {
            error(sprintf('Database pull stopped: %s', $exception->getMessage()));

            return 1;
        } finally {
            $this->removeLocalDump($dumpFile);
        }
    }

    public function pushDatabase(): int
    {
        $localDb = $this->localDatabaseName();
        $outputCallback = $this->outputCallback();
        $dumpFile = $this->localDumpFile('push');
        $remoteDumpFile = sprintf('/tmp/%s_push_%s.sql.gz', $this->remote->getSiteFolder(), date('Y-m-d_H-i-s'));
        $uploadStarted = false;

        try {
            return InterruptGuard::run(function () use ($localDb, $outputCallback, $dumpFile, $remoteDumpFile, &$uploadStarted): int {
                info('Creating compressed local database dump...');

                $dump = Process::forever()->run(
                    sprintf(
                        'set -o pipefail; mysqldump %s %s --single-transaction --quick | gzip -1 > %s',
                        $this->localMysqlFlags(),
                        escapeshellarg($localDb),
                        escapeshellarg($dumpFile),
                    ),
                    $outputCallback,
                );

                if (! $dump->successful()) {
                    warning(sprintf('Failed to dump local database: %s', $dump->errorOutput()));

                    return 1;
                }

                if (! $this->verifyDump($dumpFile)) {
                    return 1;
                }

                info('Uploading compressed database dump to remote server...');

                $uploadStarted = true;

                $upload = $this->remote->streamToRemote(
                    $dumpFile,
                    sprintf('umask 077 && cat > %s', escapeshellarg($remoteDumpFile)),
                    $outputCallback,
                );

                if (! $upload->successful()) {
                    warning(sprintf('Failed to upload database dump: %s', $upload->errorOutput()));

                    return 1;
                }

                if (! $this->verifyRemoteCopy($dumpFile, $remoteDumpFile)) {
                    return 1;
                }

                info('Importing database on remote server...');

                $import = $this->remote->executeLongRunningRemoteCommand(
                    sprintf(
                        'set -o pipefail; %s && gzip -dc %s | sudo mysql "$DB_DATABASE"',
                        $this->remoteDatabaseNameAssignment(),
                        escapeshellarg($remoteDumpFile),
                    ),
                    $outputCallback,
                );

                if (! $import->successful()) {
                    warning(sprintf('Failed to import database on remote: %s', $import->errorOutput()));

                    return 1;
                }

                info('Database pushed successfully.');

                return 0;
            });
        } catch (Throwable $exception) {
            error(sprintf('Database push stopped: %s', $exception->getMessage()));

            return 1;
        } finally {
            $this->removeLocalDump($dumpFile);

            if ($uploadStarted) {
                $this->removeRemoteDump($remoteDumpFile);
            }
        }
    }

    /**
     * A dump is only imported when gzip confirms the stream is complete (its
     * CRC and length trailer match) and mysqldump wrote its completion marker.
     * A partial download or a dump that stopped half-way never passes.
     */
    private function verifyDump(string $dumpFile): bool
    {
        info('Verifying the database dump...');

        $gzipTest = Process::forever()->run(sprintf('gzip -t %s', escapeshellarg($dumpFile)));

        if (! $gzipTest->successful()) {
            error(sprintf(
                'The database dump is incomplete or corrupt, it is not imported: %s',
                trim($gzipTest->errorOutput()) ?: 'gzip -t failed.',
            ));

            return false;
        }

        $tail = Process::forever()->run(sprintf('gzip -dc %s | tail -c 512', escapeshellarg($dumpFile)));

        if (! str_contains($tail->output(), '-- Dump completed')) {
            error('The database dump does not end with the mysqldump completion marker, so the dump stopped early. It is not imported.');

            return false;
        }

        return true;
    }

    private function verifyRemoteCopy(string $dumpFile, string $remoteDumpFile): bool
    {
        $expected = hash_file('sha256', $dumpFile);
        $result = $this->remote->executeRemoteCommand(sprintf('sha256sum %s', escapeshellarg($remoteDumpFile)));
        $actual = strtok(trim($result->output()), ' ');

        if ($result->successful() && $expected !== false && $actual === $expected) {
            return true;
        }

        error('The uploaded database dump does not match the local dump (sha256), so it is not imported.');

        return false;
    }

    private function remoteDatabaseNameAssignment(): string
    {
        return sprintf(
            'DB_DATABASE=$(grep -oP "^DB_DATABASE=\K.*" %s) && [ -n "$DB_DATABASE" ]',
            escapeshellarg($this->remoteEnvPath()),
        );
    }

    /**
     * @return Closure(int): void
     */
    private function downloadProgressCallback(): Closure
    {
        $reported = 0;

        return function (int $bytes) use (&$reported): void {
            if ($bytes - $reported < self::PROGRESS_STEP_BYTES) {
                return;
            }

            $reported = $bytes;
            info(sprintf('  %s MB downloaded (compressed)', number_format($bytes / 1024 / 1024, 0, ',', '.')));
        };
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

    /**
     * A private (0600) file in the user's own temporary directory: the dump
     * contains personal data.
     */
    private function localDumpFile(string $prefix): string
    {
        $path = tempnam(sys_get_temp_dir(), sprintf('nettt-%s-%s-', $this->remote->getSiteFolder(), $prefix));

        if ($path === false) {
            throw new RuntimeException('Could not create a local temporary file for the database dump.');
        }

        return $path;
    }

    private function removeLocalDump(string $dumpFile): void
    {
        if (is_file($dumpFile) && ! @unlink($dumpFile)) {
            warning(sprintf('Could not remove the local database dump %s, remove it manually.', $dumpFile));
        }
    }

    private function removeRemoteDump(string $remoteDumpFile): void
    {
        try {
            $result = $this->remote->executeRemoteCommand(sprintf('rm -f %s', escapeshellarg($remoteDumpFile)));
            $removed = $result->successful();
        } catch (Throwable) {
            $removed = false;
        }

        if (! $removed) {
            warning(sprintf('Could not remove the database dump %s on the server, remove it manually.', $remoteDumpFile));
        }
    }

    private function hasRemoteRsync(): bool
    {
        return spin(
            callback: fn () => $this->remote->hasRemoteRsync(),
            message: 'Checking remote server...'
        );
    }

    private function outputCallback(): Closure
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
