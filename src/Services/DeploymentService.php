<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Enums\ProjectType;
use Nettt\NetttTools\Support\DevelopmentMail;
use Nettt\NetttTools\Support\SharedPaths;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\warning;

final class DeploymentService
{
    private const DEFAULT_TIMEOUT = 900;

    /**
     * Key files under storage (Passport's oauth-private.key / oauth-public.key and the like) stay 600: league/oauth2-server
     * refuses a key that is not 600 or 660, and vm06 has other shell users, so a key must never be world-readable.
     */
    private const STORAGE_KEY_FILES = '*/storage/*.key';

    private string $owner;

    private string $group;

    private string $releasePath;

    private string $baseDir;

    private string $sharedDir;

    public function __construct()
    {
        $this->owner = config('nettt-tools.owner', 'nettt');
        $this->group = config('nettt-tools.group', 'nettt');
        $this->releasePath = base_path();
        $this->baseDir = dirname(dirname($this->releasePath));
        $this->sharedDir = $this->baseDir.'/shared';
    }

    public function run(ProjectType $type): int
    {
        if (! $this->validateEnvironment()) {
            return 1;
        }

        if (DevelopmentMail::isConfigured()) {
            warning(__(DevelopmentMail::WARNING));
        }

        info(sprintf('Running deployment for %s project...', $type->value));
        info(sprintf('Release path: %s', $this->releasePath));

        return $type->isStatamic()
            ? $this->deployStatamic()
            : $this->deployLaravel();
    }

    public function optimize(ProjectType $type): int
    {
        if (! $this->validateEnvironment()) {
            return 1;
        }

        if (DevelopmentMail::isConfigured()) {
            warning(__(DevelopmentMail::WARNING));
        }

        info('Running optimization tasks...');
        info(sprintf('Release path: %s', $this->releasePath));

        $this->ensurePublicSymlink();
        $this->ensureStorageSymlink();
        $this->ensureWritablePaths();

        if ($type->isStatamic()) {
            $this->clearStaticCache();
            info('Removed Statamic static cache...');
        }

        if (! $this->cachesWereBuiltBeforeActivation() && ! $this->rebuildApplicationCaches($type)) {
            return 1;
        }

        if ($type->isStatamic()) {
            if ($this->hasFullStaticCaching()) {
                $this->warmStaticCache();
                info('Warm static cache');
            }
        }

        info('Optimization complete.');

        return 0;
    }

    /**
     * The deploy hook runs before Envoyer activates the release and the optimize hook after it. Clearing and warming
     * in the optimize hook made the live site serve a deleted route cache and a cold Stache in the shared storage.
     *
     * Artisan commands that run before the shared content is linked (Composer's package:discover) fill the release's own
     * Stache from the repository. The watcher only picks up files newer than that checkout, and optimize:clear does not
     * reach the ReleaseStacheCache store. The Stache goes first, because a route file may put a global it reads from the
     * Stache in the application cache, which optimize:clear then flushes.
     */
    private function rebuildApplicationCaches(ProjectType $type): bool
    {
        if ($type->isStatamic() && ! $this->runArtisanCommand('php please stache:clear')) {
            return false;
        }

        if (! $this->runArtisanCommand('php artisan optimize:clear')) {
            return false;
        }

        if (! $this->runArtisanCommand('php artisan optimize')) {
            return false;
        }

        if ($type->isLaravel()) {
            return true;
        }

        $this->ensureStatamicStorageWritable();

        return $this->runArtisanCommand('php please stache:warm');
    }

    /**
     * Sites whose Envoyer project has no deploy hook still get their caches from the optimize hook.
     */
    private function cachesWereBuiltBeforeActivation(): bool
    {
        return is_file($this->releasePath.'/bootstrap/cache/config.php');
    }

    private function deployStatamic(): int
    {
        $this->linkSharedPaths(SharedPaths::statamic());

        $this->ensurePublicSymlink();
        $this->ensureWritablePaths();

        if (! $this->runNpmBuild()) {
            return 1;
        }

        $this->runTests();

        if (! $this->rebuildApplicationCaches(ProjectType::Statamic)) {
            return 1;
        }

        $this->fixFinalPermissions();

        info('Statamic deployment complete.');

        return 0;
    }

    private function deployLaravel(): int
    {
        $this->ensurePublicSymlink();
        $this->ensureStorageSymlink();
        $this->ensureWritablePaths();

        info('Running database migrations...');
        if (! $this->runArtisanCommand('php artisan migrate --force')) {
            return 1;
        }

        if (! $this->runNpmBuild()) {
            return 1;
        }

        $this->runTests();

        if (! $this->rebuildApplicationCaches(ProjectType::Laravel)) {
            return 1;
        }

        $this->fixFinalPermissions();

        info('Laravel deployment complete.');

        return 0;
    }

    /**
     * @param  array<string>  $paths
     */
    private function linkSharedPaths(array $paths): void
    {
        $this->ensureDirectory($this->sharedDir);

        foreach ($paths as $path) {
            $this->linkToShared($path);
        }

        $this->fixPermissions();
    }

    private function linkToShared(string $relativePath): void
    {
        $sharedTarget = $this->sharedDir.'/'.$relativePath;
        $releaseSrc = $this->releasePath.'/'.$relativePath;

        if (! $this->isInsideRelease($releaseSrc)) {
            error(sprintf(
                'Refusing to touch %s: path resolves outside the release (likely an Envoyer-linked folder). '.
                'Remove this path from shared paths or the deployment would delete persistent files.',
                $relativePath
            ));

            return;
        }

        if (is_dir($sharedTarget)) {
            if ($this->isEmptyDirectory($sharedTarget) && is_dir($releaseSrc) && ! is_link($releaseSrc)) {
                $this->rsyncAll($releaseSrc, $sharedTarget);
            }

            if (file_exists($releaseSrc) || is_link($releaseSrc)) {
                $this->removeRecursive($releaseSrc);
            }

            $this->ensureDirectory(dirname($releaseSrc));
            symlink($sharedTarget, $releaseSrc);
            $this->chown($releaseSrc);
            info(sprintf('Linked %s to existing shared dir', $relativePath));

            return;
        }

        $this->ensureDirectory($sharedTarget);

        if (is_dir($releaseSrc) && ! is_link($releaseSrc)) {
            $this->rsyncAll($releaseSrc, $sharedTarget);
            $this->removeRecursive($releaseSrc);
        }

        $this->ensureDirectory(dirname($releaseSrc));
        symlink($sharedTarget, $releaseSrc);
        $this->chown($releaseSrc);

        info(sprintf('Initialized shared and linked %s', $relativePath));
    }

    private function isInsideRelease(string $path): bool
    {
        $releaseReal = realpath($this->releasePath);

        if ($releaseReal === false) {
            return false;
        }

        $resolved = realpath($path);

        if ($resolved === false) {
            $parent = realpath(dirname($path));

            if ($parent === false) {
                return false;
            }

            $resolved = $parent.DIRECTORY_SEPARATOR.basename($path);
        }

        return str_starts_with($resolved, $releaseReal.DIRECTORY_SEPARATOR);
    }

    private function ensurePublicSymlink(): void
    {
        $rootPublic = $this->baseDir.'/public';
        $currentPublic = $this->baseDir.'/current/public';

        if (is_link($rootPublic) && readlink($rootPublic) === $currentPublic) {
            info('Root public already correctly symlinked to current/public.');

            return;
        }

        warning('Root public is not correctly symlinked. Replacing with symlink to current/public.');

        if (file_exists($rootPublic) || is_link($rootPublic)) {
            $this->removeRecursive($rootPublic);
        }

        if (is_dir($currentPublic)) {
            symlink($currentPublic, $rootPublic);
            $this->chown($rootPublic);
            info(sprintf('Created symlink: %s -> %s', $rootPublic, $currentPublic));
        } else {
            warning(sprintf('Cannot create symlink: %s does not exist.', $currentPublic));
        }
    }

    private function ensureStorageSymlink(): void
    {
        $publicStorage = $this->releasePath.'/public/storage';
        $storageTarget = $this->baseDir.'/current/storage/app/public';

        if (is_link($publicStorage)) {
            unlink($publicStorage);
        }

        symlink($storageTarget, $publicStorage);
        $this->chown($publicStorage);

        info(sprintf('Created storage symlink: %s -> %s', $publicStorage, $storageTarget));
    }

    private function ensureWritablePaths(): void
    {
        $paths = [
            $this->baseDir.'/storage',
            $this->releasePath.'/bootstrap/cache',
        ];

        foreach ($paths as $path) {
            $this->ensureDirectory($path);
            $this->setPermissions($path, sprintf('Setting writable permissions for %s...', $path));
        }
    }

    private function runNpmBuild(): bool
    {
        $installCommand = $this->npmInstallCommand();

        info(sprintf('Running %s and build...', $installCommand));

        if (! $this->runNpmCommand($installCommand, $this->configuredTimeout('nettt-tools.deployment.npm_install_timeout'))) {
            return false;
        }

        Process::path($this->releasePath)->run('chmod +x node_modules/.bin/*');

        if (! $this->runNpmCommand('npm run build', $this->configuredTimeout('nettt-tools.deployment.npm_build_timeout'))) {
            return false;
        }

        $this->chownRecursive($this->releasePath.'/node_modules');
        $this->chownRecursive($this->releasePath.'/public/build');
        info('NPM build completed.');

        return true;
    }

    /**
     * A committed lockfile means the release must install exactly the locked versions.
     */
    private function npmInstallCommand(): string
    {
        return is_file($this->releasePath.'/package-lock.json') ? 'npm ci' : 'npm install';
    }

    private function runNpmCommand(string $command, int $timeout): bool
    {
        try {
            $result = Process::path($this->releasePath)->timeout($timeout)->run($command);
        } catch (ProcessTimedOutException) {
            error(sprintf('%s timed out after %d seconds.', $command, $timeout));

            return false;
        }

        if (! $result->successful()) {
            error(sprintf('%s failed: %s', $command, $result->errorOutput()));

            return false;
        }

        return true;
    }

    private function configuredTimeout(string $configurationKey): int
    {
        $timeout = filter_var(
            config($configurationKey),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if ($timeout === false) {
            return self::DEFAULT_TIMEOUT;
        }

        return $timeout;
    }

    private function runTests(): void
    {
        info('Running deployment tests...');
        $timeout = $this->configuredTimeout('nettt-tools.deployment.tests_timeout');

        try {
            $result = Process::path($this->releasePath)->timeout($timeout)->run('php artisan test --group=deploy --stop-on-failure');
        } catch (ProcessTimedOutException) {
            warning(sprintf('Deployment tests timed out after %d seconds.', $timeout));

            return;
        }

        if ($result->successful()) {
            info('Deployment tests passed.');
        } else {
            warning('Deployment tests completed with issues.');
        }
    }

    private function clearStaticCache(): void
    {
        $staticPath = $this->releasePath.'/public/static';

        if (! is_dir($staticPath)) {
            return;
        }

        info('Clearing static cache...');
        Process::run(sprintf('rm -rf %s/*', escapeshellarg($staticPath)));
        info('Static cache cleared.');
    }

    private function warmStaticCache(): void
    {
        info('Warming static cache...');
        Process::path($this->releasePath)->timeout(600)->run('php artisan statamic:static:warm');
        info('Static cache warmed.');
    }

    private function hasFullStaticCaching(): bool
    {
        return config('statamic.static_caching.strategy') === 'full';
    }

    private function fixPermissions(): void
    {
        $this->setPermissions($this->sharedDir, 'Fixing shared directory permissions...');
    }

    private function ensureStatamicStorageWritable(): void
    {
        $storagePaths = [
            'storage/framework/cache/data',
            'storage/framework/views',
            'storage/framework/sessions',
            'storage/statamic',
            'storage/logs',
        ];

        foreach ($storagePaths as $relative) {
            $path = $this->releasePath.'/'.$relative;
            Process::run(sprintf('mkdir -p %s', escapeshellarg($path)));
        }

        Process::run(sprintf(
            'chmod -R u+rwX,g+rwX %s/storage',
            escapeshellarg($this->releasePath),
        ));
    }

    private function fixFinalPermissions(): void
    {
        $this->setPermissions($this->releasePath, 'Setting final permissions...', makeArtisanExecutable: true);

        info(sprintf('Final permissions set to %s:%s', $this->owner, $this->group));
    }

    private function setPermissions(string $path, string $message, bool $makeArtisanExecutable = false): void
    {
        info($message);
        $this->chownRecursive($path);
        // Use + instead of \; to batch chmod operations (much faster)
        Process::run(sprintf('find %s -type d -exec chmod 775 {} +', escapeshellarg($path)));
        Process::run(sprintf(
            'find %s -type f ! -path %s -exec chmod 664 {} +',
            escapeshellarg($path),
            escapeshellarg(self::STORAGE_KEY_FILES),
        ));
        Process::run(sprintf(
            'find %s -type f -path %s -exec chmod 600 {} +',
            escapeshellarg($path),
            escapeshellarg(self::STORAGE_KEY_FILES),
        ));

        if ($makeArtisanExecutable) {
            Process::run(sprintf('chmod +x %s/artisan', escapeshellarg($path)));
        }

        $nodeBinPath = $path.'/node_modules/.bin';
        if (is_dir($nodeBinPath)) {
            Process::run(sprintf('chmod +x %s/*', escapeshellarg($nodeBinPath)));
        }
    }

    private function runArtisanCommand(string $command): bool
    {
        $timeout = $this->configuredTimeout('nettt-tools.deployment.artisan_timeout');
        $result = Process::path($this->releasePath)->timeout($timeout)->run($command);

        if (! $result->successful()) {
            error(sprintf('%s failed: %s', $command, $result->errorOutput()));

            return false;
        }

        info($command);

        return true;
    }

    private function validateEnvironment(): bool
    {
        if (! app()->environment('production')) {
            error('Deployment tasks can only be run in production environment.');

            return false;
        }

        return true;
    }

    private function ensureDirectory(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0775, true);
        }
        $this->chown($path);
    }

    private function rsyncAll(string $src, string $dst): void
    {
        if (is_dir($src)) {
            Process::run(sprintf('rsync -a %s/ %s/', escapeshellarg($src), escapeshellarg($dst)));
            $this->chownRecursive($dst);
        }
    }

    private function removeRecursive(string $path): void
    {
        if (is_link($path) || (file_exists($path) && ! is_dir($path))) {
            unlink($path);

            return;
        }

        if (is_dir($path)) {
            Process::run(sprintf('rm -rf %s', escapeshellarg($path)));
        }
    }

    private function chown(string $path): void
    {
        @chown($path, $this->owner);
        @chgrp($path, $this->group);
    }

    private function chownRecursive(string $path): void
    {
        Process::run(sprintf('chown -R %s:%s %s', $this->owner, $this->group, escapeshellarg($path)));
    }

    private function isEmptyDirectory(string $path): bool
    {
        return is_dir($path) && count(scandir($path)) <= 2;
    }
}
