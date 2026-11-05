<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Nettt\NetttTools\Enums\Environment;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Services\DeploymentService;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\SkillsPublisher;
use Nettt\NetttTools\Services\SyncService;
use Nettt\NetttTools\Services\VersionChecker;
use Nettt\NetttTools\Support\ComposerScripts;
use Symfony\Component\Process\Process;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\info;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

final class NetttStartCommand extends Command
{
    protected $signature = 'nettt:start
        {--dev : Run development tasks directly (update dependencies & build)}
        {--deploy : Run deployment tasks (production only)}
        {--optimize : Run optimization tasks (production only)}
        {--install-skills : Publish AI skills to .ai/skills}
        {--skip-version-check : Skip the latest-version check}';

    protected $description = 'Nettt Tools - Deployment scripts and utilities for Laravel and Statamic projects';

    public function handle(
        ProjectDetector $detector,
        DeploymentService $deployment,
        SyncService $sync,
        SkillsPublisher $skills,
        VersionChecker $versionChecker,
    ): int {
        if ($this->option('install-skills')) {
            return $skills->publish();
        }

        $runsDeploymentHook = $this->option('deploy') || $this->option('optimize');

        if (! $runsDeploymentHook && ! $this->option('skip-version-check') && ! $versionChecker->guard($this)) {
            return self::FAILURE;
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
                'vm06-new-site' => 'Create new site on vm06 (Envoyer)',
                'vm06-change-domain' => 'Change domain on vm06 (Envoyer)',
                'skills' => 'Publish AI skills',
            ]
        );

        return match ($action) {
            'dev' => $this->runDev(),
            'pull' => $sync->pull($type),
            'push' => $sync->push($type),
            'vm06-new-site' => $this->runVm06NewSite(),
            'vm06-change-domain' => $this->runVm06ChangeDomain(),
            'skills' => $skills->publish(),
            default => 0,
        };
    }

    private function runVm06NewSite(): int
    {
        $domain = text(
            label: 'Domain (e.g. craithlab.com → www.craithlab.com, or nettt.n3ttt.nl)',
            required: true,
            hint: 'An apex domain always runs on www; subdomains never get www.',
        );

        $slug = text(
            label: 'Project slug (lowercase letters, numbers, hyphens)',
            required: true,
        );

        $aliases = $this->askAliases();

        $dryRun = confirm(label: 'Dry-run (preview without changes)?', default: false);

        return $this->call('nettt:vm06-new-site', [
            'domain' => $domain,
            'slug' => $slug,
            '--alias' => $aliases,
            '--dry-run' => $dryRun,
        ]);
    }

    private function runVm06ChangeDomain(): int
    {
        $oldDomain = text(
            label: 'Current domain on vm06 (e.g. desaer.n3ttt.nl)',
            required: true,
        );

        $newDomain = text(
            label: 'New domain (e.g. desaer.be → www.desaer.be)',
            required: true,
            hint: 'An apex domain always runs on www; subdomains never get www.',
        );

        $aliases = $this->askAliases();

        $dryRun = confirm(label: 'Dry-run (preview without changes)?', default: false);

        return $this->call('nettt:vm06-change-domain', [
            'old_domain' => $oldDomain,
            'new_domain' => $newDomain,
            '--alias' => $aliases,
            '--dry-run' => $dryRun,
        ]);
    }

    /**
     * @return list<string>
     */
    private function askAliases(): array
    {
        $input = text(
            label: 'Extra hostnames for the same app (optional, comma-separated)',
            placeholder: 'store.craithlab.com, qr.craithlab.com',
            hint: 'Served as-is, never with www. Leave empty when there are none.',
        );

        return array_values(array_filter(array_map('trim', explode(',', $input))));
    }

    private function runDev(): int
    {
        ComposerScripts::ensureUpdateHookInstalled();

        info('Running composer update...');
        $composerResult = $this->runInteractiveProcess(['composer', 'update']);

        if ($composerResult !== 0) {
            $this->components->error('Composer update failed with exit code '.$composerResult);

            return self::FAILURE;
        }

        if (File::exists(base_path('package.json'))) {
            info('Running npm update...');
            $npmResult = $this->runInteractiveProcess(['npm', 'update']);

            if ($npmResult !== 0) {
                $this->components->error('NPM update failed with exit code '.$npmResult);

                return self::FAILURE;
            }

            info('Starting npm run build...');
            $buildResult = $this->runInteractiveProcess(['npm', 'run', 'build']);

            if ($buildResult !== 0) {
                $this->components->error('NPM build failed with exit code '.$buildResult);

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    private function runInteractiveProcess(array $command): int
    {
        $process = new Process($command, base_path());
        $process->setTimeout(null);

        if (Process::isTtySupported()) {
            $process->setTty(true);
            $process->run();
        } else {
            $process->run(function (string $type, string $output): void {
                $this->output->write($output);
            });
        }

        return $process->getExitCode();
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
