<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Nettt\NetttTools\Support\SharedPaths;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\warning;

final class SyncService
{
    public function __construct(
        private readonly SyncStrategy $strategy,
    ) {}

    public function pull(ProjectType $type): int
    {
        if (! $this->validateEnvironment()) {
            return 1;
        }

        if (! $this->validateConnection()) {
            return 1;
        }

        if (! confirm(
            label: 'This will download content from the production server and overwrite local files. Continue?',
            default: false,
            hint: 'A local backup will be offered before syncing.'
        )) {
            warning('Sync cancelled.');

            return 0;
        }

        if (confirm(
            label: 'Create a backup of local content before syncing?',
            default: false
        )) {
            $this->createBackup($type);
        }

        $result = $this->strategy->pullAssets($type);

        if ($result !== 0) {
            return $result;
        }

        if (! $type->isStatamic()) {
            if (confirm(
                label: 'Would you like to pull the database as well?',
                default: false,
                hint: 'This will dump the remote database and import it locally.'
            )) {
                $dbResult = $this->strategy->pullDatabase();

                if ($dbResult !== 0) {
                    error('Failed to pull database.');
                }
            }
        }

        $this->invalidateCache();

        return 0;
    }

    public function push(ProjectType $type): int
    {
        if (! $this->validateEnvironment()) {
            return 1;
        }

        if (! $this->validateConnection()) {
            return 1;
        }

        warning('WARNING: This will overwrite production content with your local files!');

        if (! confirm(
            label: 'Are you sure you want to push local content to production?',
            default: false,
            hint: 'This is a destructive operation. A remote backup will be offered before pushing.'
        )) {
            warning('Push cancelled.');

            return 0;
        }

        if (! confirm(
            label: 'Please confirm again - this will overwrite PRODUCTION content.',
            default: false
        )) {
            warning('Push cancelled.');

            return 0;
        }

        if (confirm(
            label: 'Create a remote backup before pushing?',
            default: false
        )) {
            $this->strategy->createRemoteBackup($type);
        }

        $result = $this->strategy->pushAssets($type);

        if ($result !== 0) {
            return $result;
        }

        if (! $type->isStatamic()) {
            if (confirm(
                label: 'Would you like to push the database as well?',
                default: false,
                hint: 'This will replace the remote database with your local database.'
            )) {
                if (confirm(
                    label: 'FINAL WARNING: This will REPLACE the production database. Are you absolutely sure?',
                    default: false
                )) {
                    $dbResult = $this->strategy->pushDatabase();

                    if ($dbResult !== 0) {
                        error('Failed to push database.');
                    }
                }
            }
        }

        return 0;
    }

    private function createBackup(ProjectType $type): void
    {
        $backupDir = config('nettt-tools.backup.directory', 'backups');
        $prefix = config('nettt-tools.backup.prefix', 'devsync');
        $timestamp = date('Ymd-His');
        $backupFile = sprintf('%s/%s-%s.tar.gz', $backupDir, $prefix, $timestamp);

        $this->ensureDirectoryExists($backupDir);

        $paths = $type->isStatamic()
            ? array_merge(SharedPaths::statamic(), SharedPaths::statamicStorage())
            : SharedPaths::laravel();

        $existingPaths = array_filter($paths, fn ($path) => file_exists(base_path($path)));

        if (empty($existingPaths)) {
            warning('No local directories to backup.');

            return;
        }

        $result = spin(
            callback: fn () => Process::path(base_path())->timeout(300)->run(
                sprintf('tar -czf %s %s 2>/dev/null || true', $backupFile, implode(' ', $existingPaths))
            ),
            message: 'Creating backup...'
        );

        if ($result->successful() && file_exists(base_path($backupFile))) {
            info(sprintf('Backup created: %s', $backupFile));
        } else {
            warning('Backup creation completed with warnings.');
        }
    }

    private function invalidateCache(): void
    {
        spin(
            callback: function () {
                Process::path(base_path())->run('php artisan cache:clear');
                Process::path(base_path())->run('php artisan view:clear');

                if (class_exists(\Statamic\Statamic::class)) {
                    Process::path(base_path())->run('php artisan statamic:stache:clear');
                }
            },
            message: 'Invalidating cache...'
        );

        info('Cache invalidated.');
    }

    private function validateEnvironment(): bool
    {
        if (app()->environment('production')) {
            error('This command can only be run in a local environment.');

            return false;
        }

        return true;
    }

    private function validateConnection(): bool
    {
        $valid = spin(
            callback: fn () => $this->strategy->validateConnection(),
            message: 'Validating connection...'
        );

        if (! $valid) {
            error('Connection validation failed. Please check your configuration.');

            return false;
        }

        return true;
    }

    private function ensureDirectoryExists(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }
}
