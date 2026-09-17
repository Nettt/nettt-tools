<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use InvalidArgumentException;

/**
 * The single source of truth for which hostnames a vm06 site answers on.
 *
 * - An apex domain (craithlab.com) or its www variant always becomes
 *   canonical `www.craithlab.com`; the apex only redirects.
 * - A subdomain (test.craithlab.com, nettt.n3ttt.nl) is canonical as-is and
 *   never gets a www variant.
 * - Aliases (store.craithlab.com) serve the same app without redirecting and
 *   never get a www variant either.
 */
final readonly class Vm06Hostnames
{
    private const MULTI_LABEL_SUFFIXES = [
        'co.uk', 'org.uk', 'ac.uk', 'gov.uk', 'me.uk',
        'com.au', 'net.au', 'org.au',
        'co.nz', 'org.nz',
        'co.za',
    ];

    /**
     * @param  list<string>  $redirectHosts
     * @param  list<string>  $aliases
     */
    private function __construct(
        public string $canonical,
        public array $redirectHosts,
        public array $aliases,
    ) {}

    /**
     * @param  array<int, string>  $aliases  Extra hostnames that serve the same app.
     * @param  array<int, string>  $extraRedirects  Extra hostnames that redirect to the canonical host (e.g. an old test domain).
     */
    public static function fromInput(string $domain, array $aliases = [], array $extraRedirects = []): self
    {
        $host = self::normalize($domain);
        self::assertValidHostname($host);

        $bare = str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        if (self::isApex($bare)) {
            $canonical = "www.{$bare}";
            $redirectHosts = [$bare];
        } else {
            if ($host !== $bare) {
                throw new InvalidArgumentException("\"{$host}\" is a www variant of a subdomain; use \"{$bare}\" instead.");
            }

            $canonical = $host;
            $redirectHosts = [];
        }

        $normalizedAliases = [];
        foreach ($aliases as $alias) {
            $alias = self::normalize($alias);
            self::assertValidHostname($alias);

            if (str_starts_with($alias, 'www.')) {
                throw new InvalidArgumentException("Alias \"{$alias}\" may not start with www.");
            }

            if (self::isApex($alias)) {
                throw new InvalidArgumentException("Alias \"{$alias}\" is an apex domain; aliases must be subdomains (e.g. store.{$alias}).");
            }

            $normalizedAliases[] = $alias;
        }

        foreach ($extraRedirects as $redirect) {
            $redirect = self::normalize($redirect);
            self::assertValidHostname($redirect);
            $redirectHosts[] = $redirect;
        }

        $redirectHosts = array_values(array_unique($redirectHosts));
        $normalizedAliases = array_values(array_unique($normalizedAliases));

        $all = [$canonical, ...$redirectHosts, ...$normalizedAliases];
        if (count($all) !== count(array_unique($all))) {
            throw new InvalidArgumentException('A hostname cannot be canonical, a redirect and an alias at the same time: '.implode(', ', $all));
        }

        return new self($canonical, $redirectHosts, $normalizedAliases);
    }

    public static function normalize(string $input): string
    {
        $host = strtolower(trim($input));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = (string) preg_replace('#[/?\#].*$#', '', $host);
        $host = (string) preg_replace('#:\d+$#', '', $host);

        return rtrim($host, '.');
    }

    public static function isValidHostname(string $host): bool
    {
        if (strlen($host) > 253) {
            return false;
        }

        return (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/', $host);
    }

    public static function isApex(string $host): bool
    {
        $labels = explode('.', $host);

        foreach (self::MULTI_LABEL_SUFFIXES as $suffix) {
            if (str_ends_with($host, ".{$suffix}")) {
                return count($labels) === 3;
            }
        }

        return count($labels) === 2;
    }

    /**
     * Names for the Let's Encrypt certificate. The canonical host comes first,
     * because dehydrated names the certificate directory after the first name.
     *
     * @return list<string>
     */
    public function certificateNames(): array
    {
        return [$this->canonical, ...$this->redirectHosts, ...$this->aliases];
    }

    /**
     * @return list<string>
     */
    public function servedHosts(): array
    {
        return [$this->canonical, ...$this->aliases];
    }

    public function siteDirectory(): string
    {
        return $this->canonical;
    }

    public function appUrl(): string
    {
        return "https://{$this->canonical}";
    }

    private static function assertValidHostname(string $host): void
    {
        if (! self::isValidHostname($host)) {
            throw new InvalidArgumentException("\"{$host}\" is not a valid hostname.");
        }
    }
}
