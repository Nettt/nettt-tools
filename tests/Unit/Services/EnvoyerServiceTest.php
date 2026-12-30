<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;
use Nettt\NetttTools\Exceptions\EnvoyerApiException;
use Nettt\NetttTools\Services\EnvoyerService;

it('uses the old token only without a personal key', function () {
    Process::fake(['*' => Process::result(exitCode: 44)]);
    config()->set('nettt-tools.envoyer.token', 'old-token');

    expect(app(EnvoyerService::class)->isConfigured())->toBeTrue()
        ->and(app(EnvoyerService::class)->usesLegacyToken())->toBeTrue();
});

it('explains how to get access without a key and a token', function () {
    Process::fake(['*' => Process::result(exitCode: 44)]);
    config()->set('nettt-tools.envoyer.token', null);

    expect(app(EnvoyerService::class)->isConfigured())->toBeFalse()
        ->and(fn () => app(EnvoyerService::class)->listProjects())->toThrow(EnvoyerApiException::class, 'nettt:mcp-key');
});

it('does not fall back to the old token when the keychain is locked', function () {
    Process::fake(['*' => Process::result(exitCode: 36)]);
    config()->set('nettt-tools.envoyer.token', 'old-token');

    app(EnvoyerService::class)->listProjects();
})->throws(EnvoyerApiException::class, 'did not release the personal MCP key');

it('strips a trailing .git from the repository name', function (string $input, string $expected) {
    expect(EnvoyerService::normalizeRepository($input))->toBe($expected);
})->with([
    ['nettt/ols-2027.git', 'nettt/ols-2027'],
    ['nettt/ols-2027', 'nettt/ols-2027'],
    [' nettt/ols-2027.git ', 'nettt/ols-2027'],
    ['nettt/my.github-site', 'nettt/my.github-site'],
    ['git@bitbucket.org:nettt/ols-2027.git', 'nettt/ols-2027'],
    ['https://bitbucket.org/nettt/ols-2027.git', 'nettt/ols-2027'],
    ['https://user@bitbucket.org/nettt/ols-2027', 'nettt/ols-2027'],
    ['git@ssh.bitbucket.org:nettt/ols-2027.git', 'nettt/ols-2027'],
    ['git@github.com:Nettt/ols-2027.git', 'Nettt/ols-2027'],
    ['https://github.com/Nettt/ols-2027.git', 'Nettt/ols-2027'],
    ['https://github.com/Nettt/ols-2027', 'Nettt/ols-2027'],
    ['https://github.com/Nettt/ols-2027/', 'Nettt/ols-2027'],
    ['ssh://git@github.com/Nettt/ols-2027.git', 'Nettt/ols-2027'],
    ['github.com/Nettt/ols-2027', 'Nettt/ols-2027'],
    ['Nettt/ols-2027', 'Nettt/ols-2027'],
]);
