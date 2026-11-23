<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Enums;

/**
 * Source control providers, valued with the provider keys of the Envoyer API.
 */
enum GitProvider: string
{
    case GitHub = 'github';
    case Bitbucket = 'bitbucket';

    /**
     * Detect the provider from a git remote URL (SSH, HTTPS or the SSH URL
     * Envoyer returns as `repository`). Returns null for an empty or unknown
     * remote, so the caller can ask instead of guessing.
     */
    public static function fromRemote(?string $remote): ?self
    {
        $host = self::hostOf((string) $remote);

        return match (true) {
            $host === 'github.com', str_ends_with($host, '.github.com') => self::GitHub,
            $host === 'bitbucket.org', str_ends_with($host, '.bitbucket.org') => self::Bitbucket,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::GitHub => 'GitHub',
            self::Bitbucket => 'Bitbucket',
        };
    }

    /**
     * The Nettt account a new repository lives under on this provider.
     */
    public function defaultOwner(): string
    {
        return match ($this) {
            self::GitHub => 'Nettt',
            self::Bitbucket => 'nettt',
        };
    }

    private static function hostOf(string $remote): string
    {
        $remote = strtolower(trim($remote));

        if (preg_match('#^[a-z][a-z0-9+.-]*://(?:[^@/]+@)?([^/:]+)#', $remote, $matches)) {
            return $matches[1];
        }

        if (preg_match('#^(?:[^@/]+@)?([^/:]+):#', $remote, $matches)) {
            return $matches[1];
        }

        return '';
    }
}
