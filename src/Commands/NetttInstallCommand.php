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
    private const LARAVEL_BOOST_PACKAGE = 'laravel/boost';

    private const STATAMIC_MCP_PACKAGE = 'cboxdk/statamic-mcp';

    private const STATAMIC_CMS_PACKAGE = 'statamic/cms';

    private const LARAVEL_PAO_PACKAGE = 'laravel/pao';

    private const LARAVEL_FRAMEWORK_PACKAGE = 'laravel/framework';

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

        $isStatamic = $detector->detectProjectType()->isStatamic();
        $strategy = $this->resolveStrategy($isStatamic);

        info(sprintf('Nettt Tools Installation (%s)', $isStatamic ? 'Statamic' : 'Laravel'));
        $this->newLine();

        $this->suggestLaravelBoost($isStatamic);
        $this->installPao();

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
            confirm(label: 'Do you want to create backups before removing?')
        );

        $publishConfig = $this->option('force') || confirm(
            label: 'Do you want to publish the config file?'
        );

        if (! $this->option('force') && ! confirm(label: 'Proceed with installation?')) {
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
        if ($isStatamic) {
            return new StatamicInstallStrategy;
        }

        return new LaravelInstallStrategy;
    }

    private function suggestLaravelBoost(bool $isStatamic): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $isInstalled = PackageHelper::isInstalled(self::LARAVEL_BOOST_PACKAGE);
        $currentVersion = PackageHelper::getVersion(self::LARAVEL_BOOST_PACKAGE);
        $needsUpgrade = $isInstalled
            && $currentVersion !== null
            && version_compare($currentVersion, '2.0.0', '<');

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

    private function installPao(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        if (PackageHelper::isInstalled(self::LARAVEL_PAO_PACKAGE)) {
            return;
        }

        if (! $this->paoIsSupported()) {
            return;
        }

        note('Laravel PAO is not installed.');
        $this->line('  Laravel PAO compacts the output of test and analysis tools into JSON');
        $this->line('  for AI agents, saving tokens when Claude runs:');
        $this->line('  - Pest, PHPUnit and Paratest');
        $this->line('  - PHPStan and Rector');
        $this->line('  - Laravel Artisan');
        $this->newLine();

        $shouldInstall = $this->option('force') || confirm(
            label: 'Would you like to install Laravel PAO?',
            hint: 'composer require laravel/pao --dev'
        );

        if (! $shouldInstall) {
            return;
        }

        $result = spin(
            callback: fn () => Process::path(base_path())->run('composer require laravel/pao --dev'),
            message: 'Installing Laravel PAO...'
        );

        if ($result->successful()) {
            info('Laravel PAO installed successfully.');
            $this->newLine();

            return;
        }

        error('Failed to install Laravel PAO.');
        $this->line($result->errorOutput());
        $this->newLine();
    }

    private function paoIsSupported(): bool
    {
        if (PHP_VERSION_ID < 80300) {
            return false;
        }

        $frameworkVersion = PackageHelper::getVersion(self::LARAVEL_FRAMEWORK_PACKAGE);

        return $frameworkVersion !== null
            && version_compare($frameworkVersion, '12.0.0', '>=');
    }

    private function installStatamicMcp(): void
    {
        $isStatamic6 = $this->isStatamic6();
        $isInstalled = PackageHelper::isInstalled(self::STATAMIC_MCP_PACKAGE);
        $currentVersion = PackageHelper::getVersion(self::STATAMIC_MCP_PACKAGE);
        $needsUpgrade = $isStatamic6
            && $isInstalled
            && $currentVersion !== null
            && $this->statamicMcpNeedsUpgrade($currentVersion);

        if ($isInstalled && ! $needsUpgrade) {
            return;
        }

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

        $command = $isStatamic6
            ? sprintf('composer require %s:^2', self::STATAMIC_MCP_PACKAGE)
            : sprintf('composer require %s', self::STATAMIC_MCP_PACKAGE);

        $result = spin(
            callback: fn () => Process::path(base_path())->run($command),
            message: $needsUpgrade ? 'Upgrading Statamic MCP...' : 'Installing Statamic MCP...'
        );

        if (! $result->successful()) {
            warning($needsUpgrade ? 'Failed to upgrade Statamic MCP.' : 'Failed to install Statamic MCP.');
            $this->line($result->errorOutput());

            return;
        }

        info($needsUpgrade ? 'Statamic MCP upgraded successfully.' : 'Statamic MCP installed successfully.');

        $this->runStatamicMcpInstall();
    }

    private function runStatamicMcpInstall(): void
    {
        if (! $this->commandExists('mcp:statamic:install')) {
            return;
        }

        $this->newLine();
        info('Running mcp:statamic:install...');
        $this->call('mcp:statamic:install');
    }

    private function isStatamic6(): bool
    {
        $version = PackageHelper::getVersion(self::STATAMIC_CMS_PACKAGE);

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

        if ($this->option('force') || confirm(label: 'Would you like to publish AI skills to .ai/skills?')) {
            app(SkillsPublisher::class)->publishAll();
        }
    }

    private function runBoostInstall(): void
    {
        if (! PackageHelper::isInstalled(self::LARAVEL_BOOST_PACKAGE)) {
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
