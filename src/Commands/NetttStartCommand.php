<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\Environment;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Services\DeploymentService;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\SkillsPublisher;
use Nettt\NetttTools\Services\SyncService;
use Nettt\NetttTools\Support\ComposerScripts;

use function Laravel\Prompts\info;
use function Laravel\Prompts\select;
use function Laravel\Prompts\spin;

final class NetttStartCommand extends Command
{
    protected $signature = 'nettt:start
        {--dev : Run development tasks directly (update dependencies & build)}
        {--deploy : Run deployment tasks (production only)}
        {--optimize : Run optimization tasks (production only)}
        {--install-skills : Publish AI skills to .ai/skills}';

    protected $description = 'Nettt Tools - Deployment scripts and utilities for Laravel and Statamic projects';

    public function handle(
        ProjectDetector $detector,
        DeploymentService $deployment,
        SyncService $sync,
        SkillsPublisher $skills
    ): int {
        if ($this->option('install-skills')) {
            return $skills->publish();
        }

        if (! $detector->isLaravelProject()) {
            return $this->simpleMenu($skills);
        }

        $env = $detector->detectEnvironment();
        $type = $detector->detectProjectType();

        info(sprintf('Environment: %s', $env->value));
        info(sprintf('Project Type: %s', $type->value));

        if ($this->option('dev') && $env->isLocal()) {
            return $this->runDev();
        }

        if ($env->isProduction()) {
            if ($this->option('deploy')) {
                return $deployment->run($type);
            }

            if ($this->option('optimize')) {
                return $deployment->optimize($type);
            }
        }

        return match ($env) {
            Environment::Local => $this->localMenu($sync, $skills, $type),
            Environment::Production => $this->productionMenu($deployment, $type),
        };
    }

    private function simpleMenu(SkillsPublisher $skills): int
    {
        $action = select(
            label: 'What would you like to do?',
            options: [
                'dev' => 'Start development (update dependencies & run dev)',
                'skills' => 'Publish AI skills',
            ]
        );

        return match ($action) {
            'dev' => $this->runDev(),
            'skills' => $skills->publish(),
            default => 0,
        };
    }

    private function localMenu(
        SyncService $sync,
        SkillsPublisher $skills,
        ProjectType $type,
    ): int {
        $action = select(
            label: 'What would you like to do?',
            options: [
                'dev' => 'Start development (update dependencies & run build)',
                'pull' => 'Pull content/database from production',
                'push' => 'Push content/database to production',
                'skills' => 'Publish AI skills',
            ]
        );

        return match ($action) {
            'dev' => $this->runDev(),
            'pull' => $sync->pull($type),
            'push' => $sync->push($type),
            'skills' => $skills->publish(),
            default => 0,
        };
    }

    private function runDev(): int
    {
        ComposerScripts::ensureUpdateHookInstalled();

        spin(
            callback: fn () => Process::path(base_path())->run('composer update'),
            message: 'Running composer update...'
        );

        if (File::exists(base_path('package.json'))) {
            spin(
                callback: fn () => Process::path(base_path())->run('npm update'),
                message: 'Running npm update...'
            );

            info('Starting npm run build...');
            $process = new \Symfony\Component\Process\Process(['npm', 'run', 'build'], base_path());
            $process->setTty(\Symfony\Component\Process\Process::isTtySupported());
            $process->setTimeout(null);
            $process->run();
        }

        return self::SUCCESS;
    }

    private function productionMenu(
        DeploymentService $deployment,
        ProjectType $type
    ): int {
        $action = select(
            label: 'What would you like to do?',
            options: [
                'deploy' => 'Run deployment tasks',
                'optimize' => 'Run optimization tasks',
            ]
        );

        return match ($action) {
            'deploy' => $deployment->run($type),
            'optimize' => $deployment->optimize($type),
            default => 0,
        };
    }
}
