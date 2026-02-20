<?php

declare(strict_types=1);

use Nettt\NetttTools\Enums\DeploymentTarget;

it('has self-hosted and laravel-cloud values', function () {
    expect(DeploymentTarget::cases())->toHaveCount(2);
    expect(DeploymentTarget::SelfHosted->value)->toBe('self-hosted');
    expect(DeploymentTarget::LaravelCloud->value)->toBe('laravel-cloud');
});

it('can check if target is self-hosted', function () {
    expect(DeploymentTarget::SelfHosted->isSelfHosted())->toBeTrue();
    expect(DeploymentTarget::LaravelCloud->isSelfHosted())->toBeFalse();
});

it('can check if target is laravel cloud', function () {
    expect(DeploymentTarget::LaravelCloud->isLaravelCloud())->toBeTrue();
    expect(DeploymentTarget::SelfHosted->isLaravelCloud())->toBeFalse();
});
