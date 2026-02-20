<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Enums;

enum DeploymentTarget: string
{
    case SelfHosted = 'self-hosted';
    case LaravelCloud = 'laravel-cloud';

    public function isSelfHosted(): bool
    {
        return $this === self::SelfHosted;
    }

    public function isLaravelCloud(): bool
    {
        return $this === self::LaravelCloud;
    }
}
