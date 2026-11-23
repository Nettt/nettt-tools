<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Enums;

enum GitProvider: string
{
    case GitHub = 'github';
    case Bitbucket = 'bitbucket';

    public static function fromRemote(?string $remote): self
    {
        if ($remote !== null && str_contains(strtolower($remote), 'bitbucket.org')) {
            return self::Bitbucket;
        }

        return self::GitHub;
    }

    public function label(): string
    {
        return match ($this) {
            self::GitHub => 'GitHub',
            self::Bitbucket => 'Bitbucket',
        };
    }
}
