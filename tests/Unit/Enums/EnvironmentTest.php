<?php

declare(strict_types=1);

use Nettt\NetttTools\Enums\Environment;

it('has local and production values', function () {
    expect(Environment::cases())->toHaveCount(2);
    expect(Environment::Local->value)->toBe('local');
    expect(Environment::Production->value)->toBe('production');
});

it('can check if environment is local', function () {
    expect(Environment::Local->isLocal())->toBeTrue();
    expect(Environment::Production->isLocal())->toBeFalse();
});

it('can check if environment is production', function () {
    expect(Environment::Production->isProduction())->toBeTrue();
    expect(Environment::Local->isProduction())->toBeFalse();
});
