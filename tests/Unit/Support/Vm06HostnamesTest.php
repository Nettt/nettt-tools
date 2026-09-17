<?php

declare(strict_types=1);

use Nettt\NetttTools\Support\Vm06Hostnames;

it('resolves the canonical host and redirects', function (string $input, string $canonical, array $redirects) {
    $hostnames = Vm06Hostnames::fromInput($input);

    expect($hostnames->canonical)->toBe($canonical)
        ->and($hostnames->redirectHosts)->toBe($redirects)
        ->and($hostnames->aliases)->toBe([]);
})->with([
    'apex becomes www' => ['nettt.nl', 'www.nettt.nl', ['nettt.nl']],
    'www stays www' => ['www.nettt.nl', 'www.nettt.nl', ['nettt.nl']],
    'url input is normalized' => ['https://Nettt.nl/contact?x=1', 'www.nettt.nl', ['nettt.nl']],
    'port and trailing dot are stripped' => ['www.nettt.nl.:443', 'www.nettt.nl', ['nettt.nl']],
    'subdomain stays as-is' => ['test.craithlab.com', 'test.craithlab.com', []],
    'test domain stays as-is' => ['nettt.n3ttt.nl', 'nettt.n3ttt.nl', []],
    'multi-label suffix apex' => ['example.co.uk', 'www.example.co.uk', ['example.co.uk']],
    'multi-label suffix subdomain' => ['shop.example.co.uk', 'shop.example.co.uk', []],
]);

it('serves aliases without www next to the canonical host', function () {
    $hostnames = Vm06Hostnames::fromInput('craithlab.com', ['store.craithlab.com', 'QR.craithlab.com']);

    expect($hostnames->canonical)->toBe('www.craithlab.com')
        ->and($hostnames->redirectHosts)->toBe(['craithlab.com'])
        ->and($hostnames->aliases)->toBe(['store.craithlab.com', 'qr.craithlab.com'])
        ->and($hostnames->servedHosts())->toBe(['www.craithlab.com', 'store.craithlab.com', 'qr.craithlab.com'])
        ->and($hostnames->certificateNames())->toBe(['www.craithlab.com', 'craithlab.com', 'store.craithlab.com', 'qr.craithlab.com'])
        ->and($hostnames->appUrl())->toBe('https://www.craithlab.com')
        ->and($hostnames->siteDirectory())->toBe('www.craithlab.com');
});

it('adds extra redirect hosts', function () {
    $hostnames = Vm06Hostnames::fromInput('www.mecona.be', [], ['mecona.n3ttt.nl']);

    expect($hostnames->redirectHosts)->toBe(['mecona.be', 'mecona.n3ttt.nl']);
});

it('rejects invalid input', function (string $domain, array $aliases, array $redirects, string $message) {
    expect(fn () => Vm06Hostnames::fromInput($domain, $aliases, $redirects))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no tld' => ['localhost', [], [], 'not a valid hostname'],
    'invalid characters' => ['nettt_site.nl', [], [], 'not a valid hostname'],
    'www on a subdomain' => ['www.store.craithlab.com', [], [], 'www variant of a subdomain'],
    'alias with www' => ['craithlab.com', ['www.store.craithlab.com'], [], 'may not start with www.'],
    'apex alias' => ['test.craithlab.com', ['craithlab.com'], [], 'is an apex domain'],
    'alias equals canonical' => ['test.craithlab.com', ['test.craithlab.com'], [], 'cannot be canonical, a redirect and an alias'],
    'redirect equals canonical' => ['www.nettt.nl', [], ['www.nettt.nl'], 'cannot be canonical, a redirect and an alias'],
]);
