<?php

declare(strict_types=1);

use Nettt\NetttTools\Services\VersionChecker;

beforeEach(function (): void {
    $this->cacheDir = sys_get_temp_dir().'/nettt-tools-version-test-'.bin2hex(random_bytes(4));
    mkdir($this->cacheDir, 0755, true);
    $this->checker = new VersionChecker($this->cacheDir);
});

afterEach(function (): void {
    if (is_dir($this->cacheDir)) {
        foreach (glob($this->cacheDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->cacheDir);
    }
});

it('detects dev versions', function (): void {
    expect($this->checker->isDevVersion('dev-main'))->toBeTrue();
    expect($this->checker->isDevVersion('dev-feature/x'))->toBeTrue();
    expect($this->checker->isDevVersion('1.0.x-dev'))->toBeTrue();
    expect($this->checker->isDevVersion('9999999-dev'))->toBeTrue();
    expect($this->checker->isDevVersion('1.46.3'))->toBeFalse();
    expect($this->checker->isDevVersion('2.0.0'))->toBeFalse();
});

it('parses the highest stable version from packagist json', function (): void {
    $json = json_encode([
        'packages' => [
            'nettt/nettt-tools' => [
                ['version' => '1.46.3', 'version_normalized' => '1.46.3.0'],
                ['version' => '1.47.0', 'version_normalized' => '1.47.0.0'],
                ['version' => '1.46.2', 'version_normalized' => '1.46.2.0'],
                ['version' => '2.0.0-beta1', 'version_normalized' => '2.0.0.0-beta1'],
                ['version' => 'dev-main', 'version_normalized' => 'dev-main'],
            ],
        ],
    ]);

    expect($this->checker->parseLatestVersion($json))->toBe('1.47.0');
});

it('strips a leading v from the version', function (): void {
    $json = json_encode([
        'packages' => [
            'nettt/nettt-tools' => [
                ['version' => 'v1.0.0', 'version_normalized' => '1.0.0.0'],
            ],
        ],
    ]);

    expect($this->checker->parseLatestVersion($json))->toBe('1.0.0');
});

it('returns null for malformed packagist data', function (): void {
    expect($this->checker->parseLatestVersion('not json'))->toBeNull();
    expect($this->checker->parseLatestVersion(json_encode(['packages' => []])))->toBeNull();
    expect($this->checker->parseLatestVersion(json_encode([])))->toBeNull();
});

it('reads a cached version when fresh', function (): void {
    $cachePath = $this->cacheDir.'/nettt-tools-version-check.json';
    file_put_contents($cachePath, json_encode(['version' => '1.99.0', 'cached_at' => time()]));

    expect($this->checker->getLatestVersion())->toBe('1.99.0');
});

it('ignores a stale cache older than one hour', function (): void {
    $cachePath = $this->cacheDir.'/nettt-tools-version-check.json';
    file_put_contents($cachePath, json_encode(['version' => '1.99.0', 'cached_at' => time() - 7200]));
    touch($cachePath, time() - 7200);

    $cached = (new ReflectionClass($this->checker))->getMethod('readCache');
    $cached->setAccessible(true);

    expect($cached->invoke($this->checker))->toBeNull();
});

it('clears the cache file', function (): void {
    $cachePath = $this->cacheDir.'/nettt-tools-version-check.json';
    file_put_contents($cachePath, json_encode(['version' => '1.0.0', 'cached_at' => time()]));

    expect(is_file($cachePath))->toBeTrue();

    $this->checker->clearCache();

    expect(is_file($cachePath))->toBeFalse();
});
