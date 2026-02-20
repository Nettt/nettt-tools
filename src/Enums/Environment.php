<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Enums;

enum Environment: string
{
    case Local = 'local';
    case Production = 'production';

    public function isLocal(): bool
    {
        return $this === self::Local;
    }

    public function isProduction(): bool
    {
        return $this === self::Production;
    }
}
