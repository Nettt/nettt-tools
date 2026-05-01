<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\SkillsPublisher;
use Nettt\NetttTools\Services\VersionChecker;
use Nettt\NetttTools\Support\ComposerScripts;
use Nettt\NetttTools\Support\PackageHelper;
use Symfony\Component\Process\Process;

use function Laravel\Prompts\info;

final class NetttUpdateCommand extends Command
{
    protected $signature = 'nettt:update {--skip-version-check : Skip the latest-version check}';

    protected $description = 'Run post-update tasks (triggered after composer update)';

    public function handle(ProjectDetector $detector, VersionChecker $versionChecker): int
    {
        $versionChecker->clearCache();

        if (! $this->option('skip-version-check') && ! $versionChecker->guard($this)) {
            return self::FAILURE;
        }

        $this->updateBoost();
        $this->updateStatamicMcp($detector);
        $this->publishSkills();

        return self::SUCCESS;
    }

    private function updateBoost(): void
    {
        if (! $this->commandExists('boost:update')) {
            return;
        }

        if (ComposerScripts::hasPostUpdateHook('boost:update')) {
            return;
        }

        info('Updating Laravel Boost...');
        $this->runProcess(['php', 'artisan', 'boost:update', '--ansi']);
    }

    private function updateStatamicMcp(ProjectDetector $detector): void
    {
        if (! $detector->detectProjectType()->isStatamic()) {
            return;
        }

        if (! PackageHelper::isInstalled('cboxdk/statamic-mcp')) {
            return;
        }

        info('Updating Statamic MCP...');
        $this->runProcess(['composer', 'update', 'cboxdk/statamic-mcp', '--dev', '--no-scripts']);

        if ($this->commandExists('mcp:statamic:install')) {
            info('Running Statamic MCP install...');
            $this->call('mcp:statamic:install');
        }
    }

    private function publishSkills(): void
    {
        info('Updating skills...');
        app(SkillsPublisher::class)->publishAll(silent: true);
    }

    private function runProcess(array $command): void
    {
        $process = new Process($command, base_path());
        $process->setTimeout(null);

        if (Process::isTtySupported()) {
            $process->setTty(true);
            $process->run();
        } else {
            $process->run(fn (string $type, string $output) => $this->output->write($output));
        }
    }

    private function commandExists(string $command): bool
    {
        return array_key_exists($command, $this->getApplication()->all());
    }
}
