<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Support\Facades\Process;
use RuntimeException;

final class CloudDatabaseConnection
{
    private ?array $parsedUrl = null;

    public function __construct(
        private readonly ?string $databaseUrl,
    ) {}

    public function isConfigured(): bool
    {
        return $this->databaseUrl !== null && $this->databaseUrl !== '';
    }

    public function testConnection(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $parsed = $this->parseUrl();

            $command = sprintf(
                'mysql %s -e "SELECT 1" 2>/dev/null',
                $this->buildConnectionFlags($parsed),
            );

            $result = Process::timeout(10)->run($command);

            return $result->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    public function dumpToFile(string $outputPath): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $parsed = $this->parseUrl();

            $command = sprintf(
                'mysqldump %s --single-transaction --quick %s > %s',
                $this->buildConnectionFlags($parsed),
                escapeshellarg($parsed['database']),
                escapeshellarg($outputPath)
            );

            $result = Process::timeout(600)->run($command);

            return $result->successful() && file_exists($outputPath) && filesize($outputPath) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array{host: string, port: int, user: string, password: ?string, database: string}  $parsed
     */
    private function buildConnectionFlags(array $parsed): string
    {
        $passwordFlag = $parsed['password'] !== null
            ? sprintf('-p%s', escapeshellarg($parsed['password']))
            : '';

        return sprintf(
            '-h %s -P %d -u %s %s',
            escapeshellarg($parsed['host']),
            $parsed['port'],
            escapeshellarg($parsed['user']),
            $passwordFlag,
        );
    }

    public function getHost(): string
    {
        return $this->parseUrl()['host'];
    }

    public function getPort(): int
    {
        return $this->parseUrl()['port'];
    }

    public function getUser(): string
    {
        return $this->parseUrl()['user'];
    }

    public function getPassword(): ?string
    {
        return $this->parseUrl()['password'];
    }

    public function getDatabase(): string
    {
        return $this->parseUrl()['database'];
    }

    /**
     * Parse DATABASE_URL format: mysql://user:pass@host:port/database
     * or: mysql://user:pass@host:port?name=database
     *
     * @return array{host: string, port: int, user: string, password: ?string, database: string}
     */
    private function parseUrl(): array
    {
        if ($this->parsedUrl !== null) {
            return $this->parsedUrl;
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException('Database URL is not configured.');
        }

        $parsed = parse_url($this->databaseUrl);

        if ($parsed === false || ! isset($parsed['host'])) {
            throw new RuntimeException('Invalid database URL format.');
        }

        $database = null;

        // Try to get database from path
        if (isset($parsed['path']) && $parsed['path'] !== '/') {
            $database = ltrim($parsed['path'], '/');
        }

        // Try to get database from query string (name=database format)
        if ($database === null && isset($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
            $database = $queryParams['name'] ?? $queryParams['database'] ?? $queryParams['dbname'] ?? null;
        }

        if ($database === null || $database === '') {
            throw new RuntimeException('Database name not found in URL. Use format: mysql://user:pass@host:port/database');
        }

        $this->parsedUrl = [
            'host' => $parsed['host'],
            'port' => $parsed['port'] ?? 3306,
            'user' => $parsed['user'] ?? 'root',
            'password' => isset($parsed['pass']) ? urldecode($parsed['pass']) : null,
            'database' => $database,
        ];

        return $this->parsedUrl;
    }
}
