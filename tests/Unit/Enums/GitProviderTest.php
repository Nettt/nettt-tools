<?php

declare(strict_types=1);

use Nettt\NetttTools\Enums\GitProvider;

it('uses the envoyer provider keys as values', function () {
    expect(GitProvider::GitHub->value)->toBe('github');
    expect(GitProvider::Bitbucket->value)->toBe('bitbucket');
});

it('detects the provider from a git remote', function (?string $remote, GitProvider $expected) {
    expect(GitProvider::fromRemote($remote))->toBe($expected);
})->with([
    ['git@github.com:Nettt/ols-2027.git', GitProvider::GitHub],
    ['https://github.com/Nettt/ols-2027.git', GitProvider::GitHub],
    ['git@ssh.bitbucket.org:nettt/ols-2027.git', GitProvider::Bitbucket],
    ['git@bitbucket.org:nettt/ols-2027.git', GitProvider::Bitbucket],
    ['https://user@Bitbucket.org/nettt/ols-2027', GitProvider::Bitbucket],
    [null, GitProvider::GitHub],
    ['', GitProvider::GitHub],
]);

it('has a readable label', function () {
    expect(GitProvider::GitHub->label())->toBe('GitHub');
    expect(GitProvider::Bitbucket->label())->toBe('Bitbucket');
});
