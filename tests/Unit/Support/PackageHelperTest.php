<?php

declare(strict_types=1);

use Nettt\NetttTools\Support\PackageHelper;

it('detects an installed package', function () {
    expect(PackageHelper::isInstalled('illuminate/support'))->toBeTrue();
});

it('returns false for a non-installed package', function () {
    expect(PackageHelper::isInstalled('nonexistent/package'))->toBeFalse();
});

it('returns the version for an installed package', function () {
    $version = PackageHelper::getVersion('pestphp/pest');

    expect($version)->not->toBeNull()
        ->and($version)->toMatch('/^\d+\.\d+/');
});

it('returns null for a non-installed package version', function () {
    expect(PackageHelper::getVersion('nonexistent/package'))->toBeNull();
});
