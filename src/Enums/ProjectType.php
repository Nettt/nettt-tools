<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Enums;

enum ProjectType: string
{
    case Laravel = 'laravel';
    case Statamic = 'statamic';

    public function isStatamic(): bool
    {
        return $this === self::Statamic;
    }

    public function isLaravel(): bool
    {
        return $this === self::Laravel;
    }
}
