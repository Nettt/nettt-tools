<?php

declare(strict_types=1);

use Nettt\NetttTools\Support\NginxServerBlock;
use Nettt\NetttTools\Support\Vm06Hostnames;
use Nettt\NetttTools\Support\Vm06NginxConfig;

function nginxFixture(string $name): string
{
    return file_get_contents(__DIR__."/../../Fixtures/nginx/{$name}.conf");
}

/**
 * @return list<string>
 */
function blockSummaries(string $config): array
{
    return array_map(function (NginxServerBlock $block): string {
        $type = match (true) {
            $block->listensOnHttps() && $block->servesApplication() => 'https-app',
            $block->listensOnHttps() => 'https-redirect',
            default => 'http',
        };

        preg_match('/return 301 (\S+);/', $block->source, $target);

        return trim($type.' '.implode(' ', $block->serverNames()).' '.($target[1] ?? ''));
    }, NginxServerBlock::parseAll($config));
}

it('renders a new apex site with a www redirect', function () {
    $config = Vm06NginxConfig::forNewSite(Vm06Hostnames::fromInput('nettt.nl'), 'nettt');

    expect(blockSummaries($config))->toBe([
        'http www.nettt.nl nettt.nl https://www.nettt.nl$request_uri',
        'https-redirect nettt.nl https://www.nettt.nl$request_uri',
        'https-app www.nettt.nl',
    ])
        ->and($config)->toContain('root /srv/www/sites/www.nettt.nl/public;')
        ->and($config)->toContain('ssl_certificate /etc/dehydrated/certs/www.nettt.nl/fullchain.pem;')
        ->and($config)->toContain('fastcgi_pass unix:/run/php-fpm/nettt.sock;')
        ->and($config)->not->toContain('{{');
});

it('keeps acme challenges reachable over http', function () {
    $config = Vm06NginxConfig::forNewSite(Vm06Hostnames::fromInput('nettt.nl'), 'nettt');
    $httpBlock = NginxServerBlock::parseAll($config)[0];

    expect($httpBlock->source)->toContain('include snippets/dehydrated.conf;')
        ->and($httpBlock->source)->toContain("location / {\n        return 301");
});

it('renders a subdomain site with aliases and never adds www', function () {
    $config = Vm06NginxConfig::forNewSite(
        Vm06Hostnames::fromInput('test.craithlab.com', ['store.test.craithlab.com', 'qr.test.craithlab.com']),
        'craithlab',
    );

    expect(blockSummaries($config))->toBe([
        'http test.craithlab.com https://test.craithlab.com$request_uri',
        'http store.test.craithlab.com qr.test.craithlab.com https://$host$request_uri',
        'https-app test.craithlab.com store.test.craithlab.com qr.test.craithlab.com',
    ])->and($config)->not->toContain('www.');
});

it('repairs a site that served both www and apex without redirects', function () {
    $config = Vm06NginxConfig::rebuild(nginxFixture('www.nettt.nl.original'), Vm06Hostnames::fromInput('www.nettt.nl'));

    expect(blockSummaries($config))->toBe([
        'http www.nettt.nl nettt.nl https://www.nettt.nl$request_uri',
        'https-redirect nettt.nl https://www.nettt.nl$request_uri',
        'https-app www.nettt.nl',
    ]);
});

it('keeps the application block untouched apart from server_name, the cross-origin asset locations and the robots/favicon fallback', function (string $fixture, string $site, array $aliases, array $redirects) {
    $original = nginxFixture($fixture);
    $hostnames = Vm06Hostnames::fromInput($site, $aliases, $redirects);

    $rebuilt = Vm06NginxConfig::rebuild($original, $hostnames);

    $before = preg_replace('/^\s*server_name[^;]+;/m', '', Vm06NginxConfig::applicationBlock($original)->withCrossOriginAssets()->withApplicationFallbackForRobotsAndFavicon()->source);
    $after = preg_replace('/^\s*server_name[^;]+;/m', '', Vm06NginxConfig::applicationBlock($rebuilt)->source);

    expect($after)->toBe($before)
        ->and(Vm06NginxConfig::applicationBlock($rebuilt)->serverNames())->toBe($hostnames->servedHosts());
})->with([
    'nettt' => ['www.nettt.nl.original', 'www.nettt.nl', [], []],
    'bestboats (www served on port 80)' => ['www.bestboats.nl', 'www.bestboats.nl', [], []],
    'mecona (old test domain, redirect with root)' => ['www.mecona.be', 'www.mecona.be', [], ['mecona.n3ttt.nl']],
    'craithlab (aliases)' => ['test.craithlab.com', 'test.craithlab.com', ['store.test.craithlab.com', 'qr.test.craithlab.com'], []],
    'groenekruisleden (wrong redirect target)' => ['www.groenekruisleden.nl', 'www.groenekruisleden.nl', [], []],
    'kleingeluk (apex file name)' => ['kleingelukuitroerdalen.nl', 'kleingelukuitroerdalen.nl', [], []],
    'errors (subdomain)' => ['errors.nettt.nl', 'errors.nettt.nl', [], []],
    'desaer (redirect block after application block)' => ['www.desaer.be', 'www.desaer.be', [], []],
]);

it('produces a stable result when rebuilt twice', function (string $fixture, string $site) {
    $hostnames = Vm06Hostnames::fromInput($site);
    $once = Vm06NginxConfig::rebuild(nginxFixture($fixture), $hostnames);

    expect(Vm06NginxConfig::rebuild($once, $hostnames))->toBe($once);
})->with([
    ['www.bestboats.nl', 'www.bestboats.nl'],
    ['kleingelukuitroerdalen.nl', 'kleingelukuitroerdalen.nl'],
    ['www.groenekruisleden.nl', 'www.groenekruisleden.nl'],
]);

it('redirects the old test domain and the apex to the canonical host', function () {
    $config = Vm06NginxConfig::rebuild(
        nginxFixture('www.mecona.be'),
        Vm06Hostnames::fromInput('www.mecona.be', [], ['mecona.n3ttt.nl']),
    );

    expect(blockSummaries($config))->toBe([
        'http www.mecona.be mecona.be mecona.n3ttt.nl https://www.mecona.be$request_uri',
        'https-redirect mecona.be mecona.n3ttt.nl https://www.mecona.be$request_uri',
        'https-app www.mecona.be',
    ])->and($config)->toContain('ssl_certificate /etc/dehydrated/certs/www.mecona.be/fullchain.pem;');
});

it('fixes a redirect to the wrong host', function () {
    $config = Vm06NginxConfig::rebuild(nginxFixture('www.groenekruisleden.nl'), Vm06Hostnames::fromInput('www.groenekruisleden.nl'));

    expect($config)->not->toContain('groenekruis.n3ttt.nl')
        ->and(blockSummaries($config)[0])->toBe('http www.groenekruisleden.nl groenekruisleden.nl https://www.groenekruisleden.nl$request_uri');
});

it('applies path replacements for a domain change', function () {
    $config = Vm06NginxConfig::rebuild(
        nginxFixture('test.craithlab.com'),
        Vm06Hostnames::fromInput('craithlab.com', ['store.craithlab.com', 'qr.craithlab.com']),
        [
            '/srv/www/sites/test.craithlab.com/' => '/srv/www/sites/www.craithlab.com/',
            '/etc/dehydrated/certs/test.craithlab.com/' => '/etc/dehydrated/certs/www.craithlab.com/',
        ],
    );

    expect(blockSummaries($config))->toBe([
        'http www.craithlab.com craithlab.com https://www.craithlab.com$request_uri',
        'http store.craithlab.com qr.craithlab.com https://$host$request_uri',
        'https-redirect craithlab.com https://www.craithlab.com$request_uri',
        'https-app www.craithlab.com store.craithlab.com qr.craithlab.com',
    ])
        ->and($config)->not->toContain('test.craithlab.com')
        ->and($config)->toContain('root /srv/www/sites/www.craithlab.com/public;');
});

it('lists all server names in a config', function () {
    expect(Vm06NginxConfig::serverNames(nginxFixture('www.mecona.be')))
        ->toBe(['mecona.n3ttt.nl', 'mecona.be', 'www.mecona.be']);
});

it('refuses configs it cannot rebuild safely', function (string $config, string $message) {
    expect(fn () => Vm06NginxConfig::rebuild($config, Vm06Hostnames::fromInput('www.nettt.nl')))
        ->toThrow(RuntimeException::class, $message);
})->with([
    'no application block' => ["server {\n    listen 1.2.3.4:443 ssl;\n    server_name nettt.nl;\n    return 301 https://www.nettt.nl;\n}\n", 'found 0'],
    'unbalanced braces' => ["server {\n    listen 1.2.3.4:443 ssl;\n", 'Unbalanced'],
    'content outside server blocks' => ["upstream app { server 127.0.0.1; }\n", 'only top-level server blocks'],
]);

it('serves build assets, fonts and svg files cross-origin on a new site', function () {
    $config = Vm06NginxConfig::forNewSite(Vm06Hostnames::fromInput('nettt.nl'), 'nettt');
    $application = Vm06NginxConfig::applicationBlock($config)->source;

    expect($application)->toContain('location ^~ /build/assets/ {')
        ->and($application)->toContain('location ~* \.(?:woff2?|ttf|otf|eot|svg)$ {')
        ->and(substr_count($application, 'add_header Access-Control-Allow-Origin "*" always;'))->toBe(2)
        ->and(strpos($application, 'location ^~ /build/assets/'))->toBeLessThan(strpos($application, 'location / {'));
});

it('adds the cross-origin asset locations when rebuilding an existing site', function () {
    $rebuilt = Vm06NginxConfig::rebuild(nginxFixture('www.desaer.be'), Vm06Hostnames::fromInput('desaer.be'));

    expect(Vm06NginxConfig::applicationBlock($rebuilt)->source)->toContain('location ^~ /build/assets/ {');
});

it('adds the cross-origin asset locations only once', function () {
    $once = Vm06NginxConfig::rebuild(nginxFixture('www.desaer.be'), Vm06Hostnames::fromInput('desaer.be'));
    $twice = Vm06NginxConfig::rebuild($once, Vm06Hostnames::fromInput('desaer.be'));

    expect($twice)->toBe($once)
        ->and(substr_count($twice, 'Access-Control-Allow-Origin'))->toBe(2);
});

it('keeps a site that already sends its own cross-origin headers as it is', function () {
    $block = new NginxServerBlock(implode("\n", [
        'server {',
        '    listen 78.41.77.212:443 ssl;',
        '    root /srv/www/sites/www.nettt.nl/public;',
        '    charset utf-8;',
        '    location ^~ /build/assets/ {',
        '        add_header Access-Control-Allow-Origin "*" always;',
        '    }',
        '}',
    ]));

    expect($block->withCrossOriginAssets())->toBe($block);
});

it('places the cross-origin asset locations before the first location when there is no charset', function () {
    $block = new NginxServerBlock(implode("\n", [
        'server {',
        '    listen 78.41.77.212:443 ssl;',
        '    root /srv/www/sites/www.nettt.nl/public;',
        '    location / {',
        '        try_files $uri /index.php?$args;',
        '    }',
        '}',
    ]));

    $source = $block->withCrossOriginAssets()->source;

    expect(strpos($source, 'location ^~ /build/assets/'))->toBeLessThan(strpos($source, 'location / {'));
});

it('adds the cross-origin header to an existing build assets location instead of a duplicate one', function () {
    $block = new NginxServerBlock(implode("\n", [
        'server {',
        '    listen 78.41.77.212:443 ssl;',
        '    root /srv/www/sites/www.limburgsekentekens.nl/public;',
        '    charset utf-8;',
        '',
        '    location ^~ /build/assets/ {',
        '        include snippets/hsts.conf;',
        '        add_header Cache-Control "public, max-age=31536000, immutable";',
        '        try_files $uri =404;',
        '    }',
        '',
        '    location / {',
        '        try_files $uri /index.php?$args;',
        '    }',
        '}',
    ]));

    $source = $block->withCrossOriginAssets()->source;

    expect(substr_count($source, '/build/assets/'))->toBe(1)
        ->and($source)->toContain("    location ^~ /build/assets/ {\n        add_header Access-Control-Allow-Origin \"*\" always;\n        include snippets/hsts.conf;")
        ->and($source)->toContain('add_header Cache-Control "public, max-age=31536000, immutable";')
        ->and($source)->toContain('location ~* \.(?:woff2?|ttf|otf|eot|svg)$ {');
});

it('lets the application answer robots.txt and favicon.ico on a new site', function () {
    $application = Vm06NginxConfig::applicationBlock(
        Vm06NginxConfig::forNewSite(Vm06Hostnames::fromInput('louisraemaekers.n3ttt.nl'), 'louisraemaekers'),
    )->source;

    expect($application)
        ->toContain('location = /robots.txt  { access_log off; log_not_found off; try_files $uri /index.php?$query_string; }')
        ->toContain('location = /favicon.ico { access_log off; log_not_found off; try_files $uri /index.php?$query_string; }');
});

it('adds the application fallback for robots.txt and favicon.ico when rebuilding an existing site', function () {
    $original = nginxFixture('www.desaer.be');

    expect(Vm06NginxConfig::applicationBlock($original)->source)
        ->toContain('location = /robots.txt  { access_log off; log_not_found off; }');

    $rebuilt = Vm06NginxConfig::applicationBlock(
        Vm06NginxConfig::rebuild($original, Vm06Hostnames::fromInput('desaer.be')),
    )->source;

    expect($rebuilt)
        ->toContain('location = /robots.txt  { access_log off; log_not_found off; try_files $uri /index.php?$query_string; }')
        ->toContain('location = /favicon.ico { access_log off; log_not_found off; try_files $uri /index.php?$query_string; }')
        ->and(substr_count($rebuilt, 'try_files $uri /index.php?$query_string;'))->toBe(2);
});

it('adds the robots.txt and favicon.ico fallback only once', function () {
    $hostnames = Vm06Hostnames::fromInput('desaer.be');
    $once = Vm06NginxConfig::rebuild(nginxFixture('www.desaer.be'), $hostnames);

    expect(Vm06NginxConfig::rebuild($once, $hostnames))->toBe($once);
});

it('keeps a robots.txt location that already has its own try_files', function () {
    $block = new NginxServerBlock(implode("\n", [
        'server {',
        '    listen 78.41.77.212:443 ssl;',
        '    location = /robots.txt { try_files /robots-production.txt =404; }',
        '    location = /favicon.ico {',
        '        access_log off;',
        '        log_not_found off;',
        '    }',
        '}',
    ]));

    expect($block->withApplicationFallbackForRobotsAndFavicon()->source)->toBe(implode("\n", [
        'server {',
        '    listen 78.41.77.212:443 ssl;',
        '    location = /robots.txt { try_files /robots-production.txt =404; }',
        '    location = /favicon.ico {',
        '        access_log off;',
        '        log_not_found off;',
        '        try_files $uri /index.php?$query_string;',
        '    }',
        '}',
    ]));
});
