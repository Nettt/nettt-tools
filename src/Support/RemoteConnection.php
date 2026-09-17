<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Closure;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use RuntimeException;

final class RemoteConnection
{
    public function __construct(
        private readonly string $host,
        private readonly string $user,
        private readonly int $port,
        private readonly string $basePath,
        private readonly ?string $siteFolder,
    ) {}

    private const SSH_OPTIONS = [
        'BatchMode=yes',
        'ConnectTimeout=10',
        'ServerAliveInterval=15',
        'ServerAliveCountMax=4',
        'PreferredAuthentications=publickey',
        'StrictHostKeyChecking=accept-new',
    ];

    public function getSshCommand(): string
    {
        return sprintf(
            'ssh -p %d %s %s@%s',
            $this->port,
            $this->sshOptionsString(),
            $this->user,
            $this->host,
        );
    }

    private function sshOptionsString(): string
    {
        return implode(' ', array_map(
            fn (string $option): string => '-o '.$option,
            self::SSH_OPTIONS,
        ));
    }

    public function getSiteFolder(): string
    {
        if ($this->siteFolder === null) {
            throw new RuntimeException('REMOTE_SITE_FOLDER is not set. Please set it in your environment or .env file.');
        }

        return $this->siteFolder;
    }

    public function getRemotePath(string $relativePath): string
    {
        return sprintf('%s/%s/%s', $this->basePath, $this->getSiteFolder(), $relativePath);
    }

    public function getSharedPath(string $relativePath): string
    {
        return sprintf('%s/%s/shared/%s', $this->basePath, $this->getSiteFolder(), $relativePath);
    }

    public function hasRsyncInstalled(): bool
    {
        $result = Process::run('command -v rsync');

        return $result->successful();
    }

    public function hasRemoteRsync(): bool
    {
        $result = Process::run(sprintf(
            '%s "command -v rsync >/dev/null 2>&1"',
            $this->getSshCommand()
        ));

        return $result->successful();
    }

    public function rsyncFromRemote(string $remotePath, string $localPath, bool $delete = true, ?Closure $onOutput = null): ProcessResult
    {
        $source = sprintf('%s@%s:%s/', $this->user, $this->host, $remotePath);

        return $this->runRsync($source, $localPath.'/', $delete, $onOutput);
    }

    public function rsyncToRemote(string $localPath, string $remotePath, bool $delete = false, ?Closure $onOutput = null): ProcessResult
    {
        $destination = sprintf('%s@%s:%s/', $this->user, $this->host, $remotePath);

        return $this->runRsync($localPath.'/', $destination, $delete, $onOutput);
    }

    private function runRsync(string $source, string $destination, bool $delete, ?Closure $onOutput = null): ProcessResult
    {
        $deleteFlag = $delete ? '--delete ' : '';

        $command = sprintf(
            'rsync -az %s--itemize-changes --human-readable --progress --exclude ".gitignore" --exclude ".gitkeep" -e "ssh -p %d %s" %s %s',
            $deleteFlag,
            $this->port,
            $this->sshOptionsString(),
            $source,
            $destination
        );

        return Process::timeout(3600)->run($command, $onOutput);
    }

    public function scpToRemote(string $localPath, string $remotePath, ?Closure $onOutput = null): ProcessResult
    {
        $command = sprintf(
            'scp -P %d %s %s %s@%s:%s',
            $this->port,
            $this->sshOptionsString(),
            escapeshellarg($localPath),
            $this->user,
            $this->host,
            escapeshellarg($remotePath)
        );

        return Process::timeout(600)->run($command, $onOutput);
    }

    public function scpFromRemote(string $remotePath, string $localPath, ?Closure $onOutput = null): ProcessResult
    {
        $command = sprintf(
            'scp -P %d %s %s@%s:%s %s',
            $this->port,
            $this->sshOptionsString(),
            $this->user,
            $this->host,
            escapeshellarg($remotePath),
            escapeshellarg($localPath)
        );

        return Process::timeout(600)->run($command, $onOutput);
    }

    public function executeRemoteCommand(string $command, ?Closure $onOutput = null): ProcessResult
    {
        return Process::timeout(120)->run(sprintf(
            '%s %s',
            $this->getSshCommand(),
            escapeshellarg($command)
        ), $onOutput);
    }

    public function ensureRemoteDirectoryExists(string $path): ProcessResult
    {
        return $this->executeRemoteCommand(sprintf('mkdir -p %s', escapeshellarg($path)));
    }

    public function remoteDirectoryExists(string $path): bool
    {
        $result = $this->executeRemoteCommand(sprintf(
            "test -d %s && echo 'EXISTS' || echo 'NOT_FOUND'",
            escapeshellarg($path),
        ));

        return str_contains($result->output(), 'EXISTS');
    }

    /**
     * Read a (root-owned) file on the remote server. Returns null when the
     * file does not exist or cannot be read.
     */
    public function readRemoteFile(string $path): ?string
    {
        $result = $this->executeRemoteCommand(sprintf(
            'sudo test -f %1$s && sudo cat %1$s',
            escapeshellarg($path),
        ));

        return $result->successful() ? $result->output() : null;
    }

    /**
     * Upload string contents to a file on the remote server via a local
     * temporary file.
     */
    public function uploadContents(string $contents, string $remotePath): ProcessResult
    {
        $localPath = tempnam(sys_get_temp_dir(), 'nettt-vm06-');

        if ($localPath === false) {
            throw new RuntimeException('Could not create a local temporary file.');
        }

        try {
            file_put_contents($localPath, $contents);

            $directory = $this->ensureRemoteDirectoryExists(dirname($remotePath));
            if (! $directory->successful()) {
                return $directory;
            }

            return $this->scpToRemote($localPath, $remotePath);
        } finally {
            @unlink($localPath);
        }
    }

    public function executeLongRunningRemoteCommand(string $command, ?Closure $onOutput = null): ProcessResult
    {
        return Process::timeout(3600)->run(sprintf(
            '%s %s',
            $this->getSshCommand(),
            escapeshellarg($command)
        ), $onOutput);
    }

    public function testConnection(): bool
    {
        return $this->probeConnection()->successful();
    }

    public function probeConnection(): ProcessResult
    {
        return Process::timeout(15)->run(sprintf(
            '%s "echo ok"',
            $this->getSshCommand()
        ));
    }
}
