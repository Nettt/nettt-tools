<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Aws\S3\S3Client;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class CloudBucketConnection
{
    private ?S3Client $client = null;

    public function __construct(
        private readonly ?string $bucket,
        private readonly string $region,
        private readonly ?string $endpoint,
        private readonly ?string $accessKey,
        private readonly ?string $secretKey,
    ) {}

    public function isConfigured(): bool
    {
        return $this->bucket !== null
            && $this->accessKey !== null
            && $this->secretKey !== null;
    }

    public function testConnection(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $this->getClient()->headBucket([
                'Bucket' => $this->bucket,
            ]);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function syncFromBucket(string $remotePath, string $localPath): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $this->ensureDirectoryExists($localPath);

            $objects = $this->getClient()->listObjectsV2([
                'Bucket' => $this->bucket,
                'Prefix' => $this->normalizePath($remotePath),
            ]);

            $contents = $objects->get('Contents') ?? [];

            foreach ($contents as $object) {
                $key = $object['Key'];
                $relativePath = $this->getRelativePath($remotePath, $key);
                $targetPath = rtrim($localPath, '/').'/'.$relativePath;

                $this->ensureDirectoryExists(dirname($targetPath));

                $result = $this->getClient()->getObject([
                    'Bucket' => $this->bucket,
                    'Key' => $key,
                ]);

                file_put_contents($targetPath, $result['Body']);
            }

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function syncToBucket(string $localPath, string $remotePath): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            if (! is_dir($localPath)) {
                return false;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($localPath, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $file) {
                if ($file->isDir()) {
                    continue;
                }

                $relativePath = str_replace($localPath.'/', '', $file->getPathname());
                $key = $this->normalizePath($remotePath.'/'.$relativePath);

                $this->getClient()->putObject([
                    'Bucket' => $this->bucket,
                    'Key' => $key,
                    'SourceFile' => $file->getPathname(),
                ]);
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function getClient(): S3Client
    {
        if ($this->client !== null) {
            return $this->client;
        }

        if (! class_exists(S3Client::class)) {
            throw new RuntimeException('AWS SDK is not installed. Run: composer require aws/aws-sdk-php');
        }

        $config = [
            'version' => 'latest',
            'region' => $this->region,
            'credentials' => [
                'key' => $this->accessKey,
                'secret' => $this->secretKey,
            ],
        ];

        if ($this->endpoint !== null) {
            $config['endpoint'] = $this->endpoint;
            $config['use_path_style_endpoint'] = true;
        }

        $this->client = new S3Client($config);

        return $this->client;
    }

    private function normalizePath(string $path): string
    {
        return ltrim(str_replace('//', '/', $path), '/');
    }

    private function getRelativePath(string $prefix, string $key): string
    {
        $normalizedPrefix = $this->normalizePath($prefix);

        if (str_starts_with($key, $normalizedPrefix.'/')) {
            return substr($key, strlen($normalizedPrefix) + 1);
        }

        if (str_starts_with($key, $normalizedPrefix)) {
            return substr($key, strlen($normalizedPrefix));
        }

        return basename($key);
    }

    private function ensureDirectoryExists(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }
}
