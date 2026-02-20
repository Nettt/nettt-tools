<?php

declare(strict_types=1);

use Nettt\NetttTools\Enums\ProjectType;

it('has laravel and statamic values', function () {
    expect(ProjectType::cases())->toHaveCount(2);
    expect(ProjectType::Laravel->value)->toBe('laravel');
    expect(ProjectType::Statamic->value)->toBe('statamic');
});

it('can check if project is statamic', function () {
    expect(ProjectType::Statamic->isStatamic())->toBeTrue();
    expect(ProjectType::Laravel->isStatamic())->toBeFalse();
});

it('can check if project is laravel', function () {
    expect(ProjectType::Laravel->isLaravel())->toBeTrue();
    expect(ProjectType::Statamic->isLaravel())->toBeFalse();
});
