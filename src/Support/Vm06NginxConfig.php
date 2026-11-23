<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Builds the nginx vhost for a vm06 site from {@see Vm06Hostnames}:
 *
 * 1. :80 for the canonical host + redirect hosts → https://<canonical>
 * 2. :80 for aliases → https://$host (only when there are aliases)
 * 3. :443 for redirect hosts → https://<canonical> (only when there are redirect hosts)
 * 4. :443 application block serving the canonical host + aliases
 *
 * ACME challenges stay reachable over plain http, so certificate renewal never
 * depends on following a redirect.
 */
final class Vm06NginxConfig
{
    private const IPV4 = '78.41.77.212';

    private const IPV6 = '2001:4038:0:119::7';

    private const STATUS_ALLOWED = ['83.137.20.113', '83.137.20.114', '2001:4038:0:20::113'];

    public static function forNewSite(Vm06Hostnames $hostnames, string $phpFpmPool): string
    {
        $stub = File::get(self::stubPath());

        $application = new NginxServerBlock(strtr(trim($stub), [
            '{{ server_names }}' => implode(' ', $hostnames->servedHosts()),
            '{{ certificate_directory }}' => $hostnames->canonical,
            '{{ site_directory }}' => $hostnames->siteDirectory(),
            '{{ php_fpm_pool }}' => $phpFpmPool,
        ]))->withCrossOriginAssets();

        return self::render($hostnames, $application, $hostnames->canonical);
    }

    /**
     * Rebuild an existing vhost: the https application block (with all its
     * site-specific customisations) is kept, every http block and every
     * redirect-only block is regenerated.
     *
     * @param  array<string, string>  $replacements  Literal replacements applied to the application block (e.g. old site paths).
     */
    public static function rebuild(string $existing, Vm06Hostnames $hostnames, array $replacements = []): string
    {
        $application = self::applicationBlock($existing)
            ->withReplacements($replacements)
            ->withServerNames($hostnames->servedHosts())
            ->withCrossOriginAssets()
            ->withApplicationFallbackForRobotsAndFavicon();

        $certificateDirectory = $application->certificateDirectory();

        if ($certificateDirectory === null) {
            throw new RuntimeException('The https application block has no /etc/dehydrated/certs/<name>/ ssl_certificate.');
        }

        return self::render($hostnames, $application, $certificateDirectory);
    }

    public static function applicationBlock(string $config): NginxServerBlock
    {
        $applicationBlocks = array_values(array_filter(
            NginxServerBlock::parseAll($config),
            fn (NginxServerBlock $block): bool => $block->listensOnHttps() && $block->servesApplication(),
        ));

        if (count($applicationBlocks) !== 1) {
            throw new RuntimeException(sprintf(
                'Expected exactly one https block that serves the application, found %d.',
                count($applicationBlocks),
            ));
        }

        return $applicationBlocks[0];
    }

    /**
     * @return list<string>
     */
    public static function serverNames(string $config): array
    {
        $names = [];
        foreach (NginxServerBlock::parseAll($config) as $block) {
            array_push($names, ...$block->serverNames());
        }

        return array_values(array_unique(array_filter($names, fn (string $name): bool => $name !== '_')));
    }

    /**
     * Where generated configs are uploaded before a vm06 script installs them.
     * Lives in the nettt home directory rather than the world-writable /tmp.
     */
    public static function remoteUploadPath(string $site): string
    {
        return "/home/nettt/tmp/nettt-vm06/{$site}.conf";
    }

    public static function stubPath(): string
    {
        return dirname(__DIR__, 2).'/resources/vm06/nginx-site.conf.stub';
    }

    private static function render(Vm06Hostnames $hostnames, NginxServerBlock $application, string $certificateDirectory): string
    {
        $blocks = [
            self::httpBlock(
                [$hostnames->canonical, ...$hostnames->redirectHosts],
                "https://{$hostnames->canonical}\$request_uri",
                withStatus: true,
            ),
        ];

        if ($hostnames->aliases !== []) {
            $blocks[] = self::httpBlock($hostnames->aliases, 'https://$host$request_uri', withStatus: false);
        }

        if ($hostnames->redirectHosts !== []) {
            $blocks[] = self::httpsRedirectBlock($hostnames, $certificateDirectory);
        }

        $blocks[] = $application->source;

        return implode("\n\n", $blocks)."\n";
    }

    /**
     * @param  list<string>  $names
     */
    private static function httpBlock(array $names, string $target, bool $withStatus): string
    {
        $lines = [
            'server {',
            '    listen '.self::IPV4.':80;',
            '    listen ['.self::IPV6.']:80;',
            '',
            '    server_name '.implode(' ', $names).';',
            '',
            '    include snippets/dehydrated.conf;',
            '    include snippets/blockuseragents.conf;',
            '',
            '    location / {',
            "        return 301 {$target};",
            '    }',
        ];

        if ($withStatus) {
            $lines[] = '';
            $lines[] = '    location /nginx_status {';
            $lines[] = '        stub_status on;';
            $lines[] = '        access_log off;';
            foreach (self::STATUS_ALLOWED as $address) {
                $lines[] = "        allow {$address};";
            }
            $lines[] = '        deny all;';
            $lines[] = '    }';
        }

        $lines[] = '}';

        return implode("\n", $lines);
    }

    private static function httpsRedirectBlock(Vm06Hostnames $hostnames, string $certificateDirectory): string
    {
        return implode("\n", [
            'server {',
            '    listen '.self::IPV4.':443 quic;',
            '    listen '.self::IPV4.':443 ssl;',
            '    listen ['.self::IPV6.']:443 quic;',
            '    listen ['.self::IPV6.']:443 ssl;',
            '',
            '    http2 on;',
            '',
            '    server_name '.implode(' ', $hostnames->redirectHosts).';',
            '',
            "    ssl_certificate /etc/dehydrated/certs/{$certificateDirectory}/fullchain.pem;",
            "    ssl_certificate_key /etc/dehydrated/certs/{$certificateDirectory}/privkey.pem;",
            '',
            '    include snippets/hsts.conf;',
            '    include snippets/ssl.conf;',
            '    include snippets/blockuseragents.conf;',
            '',
            '    location / {',
            "        return 301 https://{$hostnames->canonical}\$request_uri;",
            '    }',
            '}',
        ]);
    }
}
