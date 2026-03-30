<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Support\ComposerScripts;

use function Laravel\Prompts\info;

final class NetttUpdateCommand extends Command
{
    protected $signature = 'nettt:update';

    protected $description = 'Run post-update tasks (triggered after composer update)';

    public function handle(): int
    {
        if (! File::exists(base_path('boost.json'))) {
            return self::SUCCESS;
        }

        if (! array_key_exists('boost:update', $this->getApplication()->all())) {
            return self::SUCCESS;
        }

        if (ComposerScripts::hasPostUpdateHook('boost:update')) {
            return self::SUCCESS;
        }

        info('Updating Laravel Boost...');

        $process = new \Symfony\Component\Process\Process(['php', 'artisan', 'boost:update', '--ansi'], base_path());
        $process->setTimeout(null);

        if (\Symfony\Component\Process\Process::isTtySupported()) {
            $process->setTty(true);
            $process->run();
        } else {
            $process->run(function (string $type, string $output): void {
                $this->output->write($output);
            });
        }

        if ($process->getExitCode() !== 0) {
            $this->components->error('Laravel Boost update failed with exit code ' . $process->getExitCode());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
