<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Support\ComposerScripts;

use function Laravel\Prompts\spin;

final class NetttUpdateCommand extends Command
{
    protected $signature = 'nettt:update';

    protected $description = 'Run post-update tasks (triggered after composer update)';

    public function handle(): int
    {
        if (! File::exists(base_path('boost.json'))) {
            return self::SUCCESS;
        }

        if (ComposerScripts::hasPostUpdateHook('boost:update')) {
            return self::SUCCESS;
        }

        spin(
            callback: fn () => Process::path(base_path())->run('php artisan boost:update'),
            message: 'Updating Laravel Boost...'
        );

        return self::SUCCESS;
    }
}
