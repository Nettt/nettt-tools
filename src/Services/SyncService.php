<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Strategies\Sync\SyncStrategy;
use Statamic\Statamic;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\text;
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
            label: 'Are you sure you want to pull from production?',
            default: false,
            hint: 'This will overwrite local content with production data.'
        )) {
            warning('Pull cancelled.');

            return 0;
        }

        $choices = $this->askSyncChoices($type);

        if (! $choices['database'] && ! $choices['content'] && ! $choices['files']) {
            warning('Nothing selected. Pull cancelled.');

            return 0;
        }

        if (! $this->preflightPull($type, $choices)) {
            return 1;
        }

        return $this->runPull($type, $choices);
    }

    /**
     * Non-interactive pull. Skips the confirmation and per-target prompts so it
     * can run from scripts, skills, or non-TTY environments.
     *
     * @param  array{database: bool, content: bool, files: bool}  $choices
     */
    public function pullDirect(ProjectType $type, array $choices): int
    {
        if (! $this->validateEnvironment()) {
            return 1;
        }

        if (! $this->validateConnection()) {
            return 1;
        }

        if (! $choices['database'] && ! $choices['content'] && ! $choices['files']) {
            warning('Nothing selected. Pull cancelled.');

            return 0;
        }

        if (! $this->preflightPull($type, $choices)) {
            return 1;
        }

        return $this->runPull($type, $choices);
    }

    /**
     * @param  array{database: bool, content: bool, files: bool}  $choices
     */
    private function runPull(ProjectType $type, array $choices): int
    {
        if ($choices['database']) {
            $dbResult = $this->strategy->pullDatabase();

            if ($dbResult !== 0) {
                error('Failed to pull database.');

                return $dbResult;
            }
        }

        if ($choices['content']) {
            $result = $this->strategy->pullStatamicContent();

            if ($result !== 0) {
                error('Pull stopped: flat-file content sync failed.');

                return $result;
            }
        }

        if ($choices['files']) {
            $result = $this->strategy->pullAssets($type);

            if ($result !== 0) {
                error('Pull stopped: file sync failed.');

                return $result;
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

        $confirmation = text(
            label: 'Type CONFIRM (uppercase) to push to production',
            required: false,
        );

        if ($confirmation !== 'CONFIRM') {
            warning('Push cancelled.');

            return 0;
        }

        $choices = $this->askSyncChoices($type);

        if (! $choices['database'] && ! $choices['content'] && ! $choices['files']) {
            warning('Nothing selected. Push cancelled.');

            return 0;
        }

        if (! $this->preflightPush($type, $choices)) {
            return 1;
        }

        if ($choices['database']) {
            $dbResult = $this->strategy->pushDatabase();

            if ($dbResult !== 0) {
                error('Failed to push database.');

                return $dbResult;
            }
        }

        if ($choices['content']) {
            $result = $this->strategy->pushStatamicContent();

            if ($result !== 0) {
                error('Push stopped: flat-file content sync failed.');

                return $result;
            }
        }

        if ($choices['files']) {
            $result = $this->strategy->pushAssets($type);

            if ($result !== 0) {
                error('Push stopped: file sync failed.');

                return $result;
            }
        }

        return 0;
    }

    /**
     * @return array{database: bool, content: bool, files: bool}
     */
    private function askSyncChoices(ProjectType $type): array
    {
        if ($type->isStatamic()) {
            $syncContent = confirm(
                label: 'Do you want to synchronise the flat-file content?',
                default: true,
                hint: 'Content, users, and form/blueprint resources.',
            );

            $syncFiles = confirm(
                label: 'Do you want to synchronise the files?',
                default: false,
                hint: 'Media under public/assets.',
            );

            return ['database' => false, 'content' => $syncContent, 'files' => $syncFiles];
        }

        $syncDatabase = confirm(
            label: 'Do you want to synchronise the database?',
            default: true,
        );

        $syncFiles = confirm(
            label: 'Do you want to synchronise the files?',
            default: false,
        );

        return ['database' => $syncDatabase, 'content' => false, 'files' => $syncFiles];
    }

    /**
     * @param  array{database: bool, content: bool, files: bool}  $choices
     */
    private function preflightPull(ProjectType $type, array $choices): bool
    {
        $ok = true;

        if ($choices['database']) {
            if (! spin(fn () => $this->strategy->remoteDatabaseExists(), 'Checking remote database...')) {
                error('Remote database not found. Check REMOTE_SITE_FOLDER and the remote .env DB_DATABASE value.');
                $ok = false;
            }

            if (! spin(fn () => $this->strategy->localDatabaseExists(), 'Checking local database...')) {
                error(sprintf(
                    'Local database "%s" does not exist. Create it first or check your local .env.',
                    (string) config('database.connections.mysql.database')
                ));
                $ok = false;
            }
        }

        if ($choices['content']) {
            $missing = spin(fn () => $this->strategy->missingRemoteContentPaths(), 'Checking remote flat-file content...');

            if (! empty($missing)) {
                error('Missing on remote: '.implode(', ', $missing));
                $ok = false;
            }
        }

        if ($choices['files']) {
            $missing = spin(fn () => $this->strategy->missingRemotePaths($type), 'Checking remote files...');

            if (! empty($missing)) {
                error('Missing on remote: '.implode(', ', $missing));
                $ok = false;
            }
        }

        return $ok;
    }

    /**
     * @param  array{database: bool, content: bool, files: bool}  $choices
     */
    private function preflightPush(ProjectType $type, array $choices): bool
    {
        $ok = true;

        if ($choices['database']) {
            if (! spin(fn () => $this->strategy->localDatabaseExists(), 'Checking local database...')) {
                error(sprintf(
                    'Local database "%s" does not exist. Nothing to push.',
                    (string) config('database.connections.mysql.database')
                ));
                $ok = false;
            }

            if (! spin(fn () => $this->strategy->remoteDatabaseExists(), 'Checking remote database...')) {
                error('Remote database not found. Check REMOTE_SITE_FOLDER and the remote .env DB_DATABASE value.');
                $ok = false;
            }
        }

        if ($choices['content']) {
            $missing = spin(fn () => $this->strategy->missingLocalContentPaths(), 'Checking local flat-file content...');

            if (! empty($missing)) {
                error('Missing locally: '.implode(', ', $missing));
                $ok = false;
            }
        }

        if ($choices['files']) {
            $missing = spin(fn () => $this->strategy->missingLocalPaths($type), 'Checking local files...');

            if (! empty($missing)) {
                error('Missing locally: '.implode(', ', $missing));
                $ok = false;
            }
        }

        return $ok;
    }

    private function invalidateCache(): void
    {
        info('Invalidating cache...');

        Process::path(base_path())->run('php artisan cache:clear');
        Process::path(base_path())->run('php artisan view:clear');

        if (class_exists(Statamic::class)) {
            Process::path(base_path())->run('php artisan statamic:stache:clear');
        }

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
}
