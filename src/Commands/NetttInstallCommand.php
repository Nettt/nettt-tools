<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Services\ProjectDetector;
use Nettt\NetttTools\Services\SkillsPublisher;
use Nettt\NetttTools\Services\VersionChecker;
use Nettt\NetttTools\Strategies\Install\InstallStrategy;
use Nettt\NetttTools\Strategies\Install\LaravelInstallStrategy;
use Nettt\NetttTools\Strategies\Install\StatamicInstallStrategy;
use Nettt\NetttTools\Support\ComposerScripts;
use Nettt\NetttTools\Support\PackageHelper;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\note;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\warning;

final class NetttInstallCommand extends Command
{
    protected $signature = 'nettt:install
        {--force : Skip confirmation prompts}
        {--keep-backups : Keep backup copies of removed files}
        {--skip-version-check : Skip the latest-version check}';

    protected $description = 'Set up nettt-tools for your project';

    public function handle(ProjectDetector $detector, VersionChecker $versionChecker): int
    {
        if (! $this->option('skip-version-check') && ! $versionChecker->guard($this)) {
            return self::FAILURE;
        }

        if (! $detector->isLaravelProject()) {
            return $this->handleNonLaravelProject();
        }

        $type = $detector->detectProjectType();
        $strategy = $this->resolveStrategy($type->isStatamic());

        info(sprintf('Nettt Tools Installation (%s)', $type->isStatamic() ? 'Statamic' : 'Laravel'));
        $this->newLine();

        $this->suggestLaravelBoost($type->isStatamic());

        $existingFiles = $this->getExistingFiles($strategy->getFilesToRemove());
        $existingDirectories = $this->getExistingDirectories($strategy->getDirectoriesToRemove());

        if (empty($existingFiles) && empty($existingDirectories)) {
            info('No legacy files found. Your project is already set up.');
            $this->publishConfig();
            ComposerScripts::ensureUpdateHookInstalled();
            $this->runBoostInstall();

            return self::SUCCESS;
        }

        note($strategy->getMigrationMessage());

        $this->displayFilesToRemove($existingFiles, $existingDirectories);

        $createBackups = $this->option('keep-backups') || (
            ! $this->option('force') &&
            confirm(
                label: 'Do you want to create backups before removing?',
                default: true
            )
        );

        $publishConfig = $this->option('force') || confirm(
            label: 'Do you want to publish the config file?',
            default: true
        );

        if (! $this->option('force') && ! confirm(
            label: 'Proceed with installation?',
            default: true
        )) {
            warning('Installation cancelled.');

            return self::SUCCESS;
        }

        if ($createBackups) {
            $this->createBackups($existingFiles, $existingDirectories);
        }

        $this->removeFiles($existingFiles);
        $this->removeDirectories($existingDirectories);

        $strategy->postRemoval();

        if ($publishConfig) {
            $this->publishConfig();
        }

        ComposerScripts::ensureUpdateHookInstalled();
        $this->displayNextSteps();
        $this->runBoostInstall();

        return self::SUCCESS;
    }

    private function handleNonLaravelProject(): int
    {
        info('Nettt Tools Installation (Non-Laravel Project)');
        $this->newLine();

        $this->suggestSkillsInstall();

        info('Installation complete!');

        return self::SUCCESS;
    }

    private function resolveStrategy(bool $isStatamic): InstallStrategy
    {
        return $isStatamic
            ? new StatamicInstallStrategy
            : new LaravelInstallStrategy;
    }

    private function suggestLaravelBoost(bool $isStatamic): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $isInstalled = $this->isLaravelBoostInstalled();
        $currentVersion = $this->getLaravelBoostVersion();
        $needsUpgrade = $isInstalled && $currentVersion !== null && version_compare($currentVersion, '2.0.0', '<');

        if ($isInstalled && ! $needsUpgrade) {
            if ($isStatamic) {
                $this->installStatamicMcp();
            }

            return;
        }

        if ($needsUpgrade) {
            warning(sprintf('Laravel Boost v%s is installed but version >= 2 is required.', $currentVersion));
            $this->line('  Upgrading to the latest version for skill support...');
            $this->newLine();
        } else {
            note('Laravel Boost is not installed.');
            $this->line('  Laravel Boost provides AI-assisted development tools including:');
            $this->line('  - MCP server for AI agents (Claude, Cursor, etc.)');
            $this->line('  - Access to Laravel documentation');
            $this->line('  - Tinker, database queries, and more');
            $this->newLine();
        }

        $shouldInstall = $needsUpgrade || $this->option('force') || confirm(
            label: 'Would you like to install Laravel Boost?',
            default: true,
            hint: 'composer require laravel/boost:^2 --dev'
        );

        if ($shouldInstall) {
            $result = spin(
                callback: fn () => Process::path(base_path())->run('composer require laravel/boost:^2 --dev'),
                message: $needsUpgrade ? 'Upgrading Laravel Boost...' : 'Installing Laravel Boost...'
            );

            if ($result->successful()) {
                info($needsUpgrade ? 'Laravel Boost upgraded successfully.' : 'Laravel Boost installed successfully.');

                if ($isStatamic) {
                    $this->installStatamicMcp();
                }

                $this->newLine();

                return;
            }

            error($needsUpgrade ? 'Failed to upgrade Laravel Boost.' : 'Failed to install Laravel Boost.');
            $this->line($result->errorOutput());
        }

        $this->suggestSkillsInstall();
        $this->newLine();
    }

    private function installStatamicMcp(): void
    {
        $isStatamic6 = $this->isStatamic6();
        $isInstalled = $this->isStatamicMcpInstalled();
        $currentVersion = $this->getStatamicMcpVersion();
        $needsUpgrade = $isStatamic6
            && $isInstalled
            && $currentVersion !== null
            && $this->statamicMcpNeedsUpgrade($currentVersion);

        if ($isInstalled && ! $needsUpgrade) {
            return;
        }

        $constraint = $isStatamic6 ? ':^2' : '';
        $command = sprintf('composer require cboxdk/statamic-mcp%s --dev', $constraint);

        if ($needsUpgrade) {
            warning(sprintf('Statamic MCP v%s is installed but a stable version >= 2 is required for Statamic 6.', $currentVersion));
            $this->line('  Upgrading to the latest stable version...');
            $this->newLine();
        } elseif ($isStatamic6) {
            note('Statamic MCP is not installed.');
            $this->line('  Statamic MCP provides AI-assisted development tools for Statamic 6.');
            $this->line('  Installing the latest stable version (>= 2)...');
            $this->newLine();
        }

        $result = spin(
            callback: fn () => Process::path(base_path())->run($command),
            message: $needsUpgrade ? 'Upgrading Statamic MCP...' : 'Installing Statamic MCP...'
        );

        if ($result->successful()) {
            info($needsUpgrade ? 'Statamic MCP upgraded successfully.' : 'Statamic MCP installed successfully.');
        } else {
            warning($needsUpgrade ? 'Failed to upgrade Statamic MCP.' : 'Failed to install Statamic MCP.');
            $this->line($result->errorOutput());
        }
    }

    private function isStatamicMcpInstalled(): bool
    {
        return $this->isPackageInstalled('cboxdk/statamic-mcp');
    }

    private function getStatamicMcpVersion(): ?string
    {
        return PackageHelper::getVersion('cboxdk/statamic-mcp');
    }

    private function isStatamic6(): bool
    {
        $version = PackageHelper::getVersion('statamic/cms');

        if ($version === null) {
            return false;
        }

        return version_compare($version, '6.0.0', '>=');
    }

    private function statamicMcpNeedsUpgrade(string $version): bool
    {
        if (preg_match('/-(alpha|beta|rc)/i', $version) === 1) {
            return true;
        }

        return version_compare($version, '2.0.0', '<');
    }

    private function suggestSkillsInstall(): void
    {
        $this->newLine();
        note('You can still use AI skills without Laravel Boost.');
        $this->line('  Skills provide context for AI agents like Claude Code.');
        $this->newLine();

        if ($this->option('force') || confirm(
            label: 'Would you like to publish AI skills to .ai/skills?',
            default: true
        )) {
            app(SkillsPublisher::class)->publishAll();
        }
    }

    private function isLaravelBoostInstalled(): bool
    {
        return PackageHelper::isInstalled('laravel/boost');
    }

    private function isPackageInstalled(string $package): bool
    {
        return PackageHelper::isInstalled($package);
    }

    private function getLaravelBoostVersion(): ?string
    {
        return PackageHelper::getVersion('laravel/boost');
    }

    private function runBoostInstall(): void
    {
        if (! $this->isLaravelBoostInstalled()) {
            return;
        }

        if (! $this->commandExists('boost:install')) {
            return;
        }

        $this->newLine();
        info('Running boost:install...');
        $this->call('boost:install');
    }

    private function commandExists(string $command): bool
    {
        return array_key_exists($command, $this->getApplication()->all());
    }

    private function getExistingFiles(array $files): array
    {
        return array_filter(
            $files,
            fn (string $file): bool => File::exists(base_path($file))
        );
    }

    private function getExistingDirectories(array $directories): array
    {
        return array_filter(
            $directories,
            fn (string $dir): bool => File::isDirectory(base_path($dir))
        );
    }

    private function displayFilesToRemove(array $files, array $directories): void
    {
        $this->newLine();
        info('Files to be removed:');

        foreach ($files as $file) {
            $this->line(sprintf('  - %s', $file));
        }

        foreach ($directories as $dir) {
            $this->line(sprintf('  - %s/ (directory)', $dir));
        }

        $this->newLine();
    }

    private function createBackups(array $files, array $directories): void
    {
        $timestamp = date('Y-m-d_His');
        $backupDir = base_path(sprintf('backups/nettt-migration-%s', $timestamp));

        File::ensureDirectoryExists($backupDir);

        foreach ($files as $file) {
            $sourcePath = base_path($file);
            $targetPath = $backupDir.'/'.$file;

            File::ensureDirectoryExists(dirname($targetPath));
            File::copy($sourcePath, $targetPath);
        }

        foreach ($directories as $dir) {
            $sourcePath = base_path($dir);
            $targetPath = $backupDir.'/'.$dir;

            if (File::isDirectory($sourcePath)) {
                File::copyDirectory($sourcePath, $targetPath);
            }
        }

        info(sprintf('Backups created in: %s', $backupDir));
    }

    private function removeFiles(array $files): void
    {
        foreach ($files as $file) {
            $path = base_path($file);

            if (File::exists($path)) {
                File::delete($path);
                $this->line(sprintf('Removed: %s', $file));
            }
        }
    }

    private function removeDirectories(array $directories): void
    {
        foreach ($directories as $dir) {
            $path = base_path($dir);

            if (File::isDirectory($path)) {
                File::deleteDirectory($path);
                $this->line(sprintf('Removed directory: %s/', $dir));
            }
        }
    }

    private function publishConfig(): void
    {
        $this->call('vendor:publish', [
            '--tag' => 'nettt-tools-config',
        ]);
    }

    private function displayNextSteps(): void
    {
        $this->newLine();
        info('Installation complete!');
        $this->newLine();
        note('Next steps:');
        $this->line('  1. Review the published config at config/nettt-tools.php');
        $this->line('  2. Ensure these environment variables are set:');
        $this->line('     - REMOTE_HOST');
        $this->line('     - REMOTE_USER');
        $this->line('     - REMOTE_SITE_FOLDER');
        $this->line('  3. Run: php artisan nettt:start');
        $this->newLine();
    }
}
