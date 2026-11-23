<?php

declare(strict_types=1);

use Nettt\NetttTools\Enums\GitProvider;

it('uses the envoyer provider keys as values', function () {
    expect(GitProvider::GitHub->value)->toBe('github')
        ->and(GitProvider::Bitbucket->value)->toBe('bitbucket');
});

it('detects the provider from a git remote', function (?string $remote, ?GitProvider $expected) {
    expect(GitProvider::fromRemote($remote))->toBe($expected);
})->with([
    'github ssh' => ['git@github.com:Nettt/louisraemaekers.git', GitProvider::GitHub],
    'github https' => ['https://github.com/Nettt/louisraemaekers.git', GitProvider::GitHub],
    'github https without .git' => ['https://github.com/Nettt/louisraemaekers', GitProvider::GitHub],
    'github ssh url' => ['ssh://git@github.com/Nettt/louisraemaekers.git', GitProvider::GitHub],
    'github ssh over 443' => ['ssh://git@ssh.github.com:443/Nettt/louisraemaekers.git', GitProvider::GitHub],
    'bitbucket ssh host' => ['git@ssh.bitbucket.org:nettt/ols-2027.git', GitProvider::Bitbucket],
    'bitbucket ssh' => ['git@bitbucket.org:nettt/ols-2027.git', GitProvider::Bitbucket],
    'bitbucket https with user' => ['https://user@Bitbucket.org/nettt/ols-2027', GitProvider::Bitbucket],
    'other host' => ['git@gitlab.com:nettt/ols-2027.git', null],
    'lookalike host' => ['git@notgithub.com:nettt/ols-2027.git', null],
    'owner/name only' => ['Nettt/louisraemaekers', null],
    'empty' => ['', null],
    'no remote' => [null, null],
]);

it('has a readable label', function () {
    expect(GitProvider::GitHub->label())->toBe('GitHub')
        ->and(GitProvider::Bitbucket->label())->toBe('Bitbucket');
});

it('knows the nettt account per provider', function () {
    expect(GitProvider::GitHub->defaultOwner())->toBe('Nettt')
        ->and(GitProvider::Bitbucket->defaultOwner())->toBe('nettt');
});
