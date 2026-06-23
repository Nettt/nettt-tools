<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\SyncService;
use Nettt\NetttTools\Services\VersionChecker;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;

final class NetttPullCommand extends Command
{
    protected $signature = 'nettt:pull
        {what=all : What to pull: all, database, content, or files}
        {--skip-version-check : Skip the latest-version check}';

    protected $description = 'Pull content, files, and/or database from production to local (non-interactive)';

    public function handle(
        ProjectDetector $detector,
        SyncService $sync,
        VersionChecker $versionChecker,
    ): int {
        if (! $this->option('skip-version-check') && ! $versionChecker->guard($this)) {
            return self::FAILURE;
        }

        if (! $detector->isLaravelProject()) {
            error('This is not a Laravel or Statamic project.');

            return self::FAILURE;
        }

        $type = $detector->detectProjectType();
        $what = strtolower((string) $this->argument('what'));

        $choices = $this->resolveChoices($type, $what);

        if ($choices === null) {
            return self::FAILURE;
        }

        info(sprintf(
            'Pulling from production (%s): %s',
            $type->value,
            implode(', ', array_keys(array_filter($choices))),
        ));

        return $sync->pullDirect($type, $choices);
    }

    /**
     * @return array{database: bool, content: bool, files: bool}|null
     */
    private function resolveChoices(ProjectType $type, string $what): ?array
    {
        return match ($what) {
            'all' => $type->isStatamic()
                ? ['database' => false, 'content' => true, 'files' => true]
                : ['database' => true, 'content' => false, 'files' => true],
            'database' => $type->isStatamic()
                ? $this->reject('Database sync is not supported for Statamic projects (flat-file content).')
                : ['database' => true, 'content' => false, 'files' => false],
            'content' => $type->isStatamic()
                ? ['database' => false, 'content' => true, 'files' => false]
                : $this->reject('Flat-file content sync only applies to Statamic projects. Use "database" or "files".'),
            'files' => ['database' => false, 'content' => false, 'files' => true],
            default => $this->reject(sprintf('Unknown target "%s". Use: all, database, content, or files.', $what)),
        };
    }

    private function reject(string $message): null
    {
        error($message);

        return null;
    }
}
