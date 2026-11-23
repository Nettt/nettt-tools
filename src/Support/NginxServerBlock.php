<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use RuntimeException;

final readonly class NginxServerBlock
{
    public function __construct(
        public string $source,
    ) {}

    /**
     * Split an nginx config file into its top-level `server { ... }` blocks.
     *
     * Comments, quoted strings and `${variable}` expressions are respected, so
     * braces inside them never influence the nesting depth. Anything other
     * than whitespace and comments outside a server block is rejected, because
     * a rebuilt file would silently drop it.
     *
     * @return list<self>
     */
    public static function parseAll(string $config): array
    {
        $blocks = [];
        $length = strlen($config);
        $depth = 0;
        $blockStart = null;
        $outside = '';
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $config[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === '#') {
                $end = strpos($config, "\n", $i);
                $i = $end === false ? $length : $end;

                continue;
            }

            if ($depth > 0 && ($char === '"' || $char === "'")) {
                $quote = $char;

                continue;
            }

            if ($char === '$' && ($config[$i + 1] ?? '') === '{') {
                $end = strpos($config, '}', $i);
                $i = $end === false ? $length : $end;

                continue;
            }

            if ($char === '{') {
                if ($depth === 0) {
                    if (! preg_match('/^\s*server\s*$/', $outside)) {
                        throw new RuntimeException('Unexpected content in nginx config: only top-level server blocks are supported, found: '.trim($outside));
                    }

                    $keywordOffset = (int) strrpos($outside, 'server');
                    $blockStart = $i - (strlen($outside) - $keywordOffset);
                    $outside = '';
                }

                $depth++;

                continue;
            }

            if ($char === '}') {
                $depth--;

                if ($depth < 0) {
                    throw new RuntimeException('Unbalanced braces in nginx config.');
                }

                if ($depth === 0 && $blockStart !== null) {
                    $blocks[] = new self(substr($config, $blockStart, $i - $blockStart + 1));
                    $blockStart = null;
                }

                continue;
            }

            if ($depth === 0) {
                $outside .= $char;
            }
        }

        if ($depth !== 0 || $quote !== null) {
            throw new RuntimeException('Unbalanced braces or quotes in nginx config.');
        }

        if (trim($outside) !== '') {
            throw new RuntimeException('Unexpected content outside server blocks in nginx config: '.trim($outside));
        }

        return $blocks;
    }

    public function listensOnHttps(): bool
    {
        return (bool) preg_match('/^\s*listen\s+(?:\S*:)?443\b/m', $this->withoutComments());
    }

    public function listensOnHttp(): bool
    {
        return (bool) preg_match('/^\s*listen\s+(?:\S*:)?80\b/m', $this->withoutComments());
    }

    /**
     * A block that actually serves the application (as opposed to a block
     * that only redirects).
     */
    public function servesApplication(): bool
    {
        if (preg_match('/(?:^|[;\s])return\s/', $this->topLevelBody())) {
            return false;
        }

        return (bool) preg_match('/^\s*(?:root|fastcgi_pass|proxy_pass)\s/m', $this->withoutComments());
    }

    /**
     * @return list<string>
     */
    public function serverNames(): array
    {
        preg_match_all('/^\s*server_name\s+([^;]+);/m', $this->withoutComments(), $matches);

        $names = [];
        foreach ($matches[1] as $list) {
            foreach (preg_split('/\s+/', trim($list)) ?: [] as $name) {
                $names[] = strtolower($name);
            }
        }

        return array_values(array_unique($names));
    }

    public function certificateDirectory(): ?string
    {
        if (preg_match('#^\s*ssl_certificate\s+/etc/dehydrated/certs/([^/\s]+)/#m', $this->withoutComments(), $match)) {
            return $match[1];
        }

        return null;
    }

    /**
     * @param  list<string>  $names
     */
    public function withServerNames(array $names): self
    {
        $count = preg_match_all('/^[ \t]*server_name\s+[^;]+;/m', $this->withoutComments());

        if ($count !== 1) {
            throw new RuntimeException("Expected exactly one server_name directive in the application block, found {$count}.");
        }

        $source = (string) preg_replace(
            '/^([ \t]*)server_name\s+[^;]+;/m',
            '${1}server_name '.implode(' ', $names).';',
            $this->source,
            1,
        );

        return new self($source);
    }

    /**
     * Proxies such as Google Translate serve the page from another origin. Without these headers the browser blocks
     * the Vite module script, fonts and CSS mask SVGs, Alpine never starts and content behind x-cloak stays hidden.
     */
    public function withCrossOriginAssets(): self
    {
        if (str_contains($this->withoutComments(), 'Access-Control-Allow-Origin')) {
            return $this;
        }

        $source = $this->source;
        $header = '        add_header Access-Control-Allow-Origin "*" always;';
        $buildAssets = '/^[ \t]*location\s+(?:\^~\s+|=\s+)?\/build\/assets\/?\s*\{[^\n]*\n/m';

        if (preg_match($buildAssets, $source, $match, PREG_OFFSET_CAPTURE)) {
            $offset = $match[0][1] + strlen($match[0][0]);
            $source = substr($source, 0, $offset).$header."\n".substr($source, $offset);
            $buildAssetsLocation = [];
        } else {
            $buildAssetsLocation = [
                '',
                '    location ^~ /build/assets/ {',
                $header,
                '        try_files $uri =404;',
                '    }',
            ];
        }

        $locations = implode("\n", [
            ...$buildAssetsLocation,
            '',
            '    location ~* \.(?:woff2?|ttf|otf|eot|svg)$ {',
            $header,
            '        try_files $uri /index.php?$args;',
            '    }',
        ]);

        if (preg_match('/^[ \t]*charset\s+[^;]+;[^\n]*\n/m', $source, $match, PREG_OFFSET_CAPTURE)) {
            $offset = $match[0][1] + strlen($match[0][0]);

            return new self(substr($source, 0, $offset).$locations."\n".substr($source, $offset));
        }

        if (preg_match('/^[ \t]*location\s/m', $source, $match, PREG_OFFSET_CAPTURE)) {
            $offset = $match[0][1];

            return new self(substr($source, 0, $offset).ltrim($locations, "\n")."\n\n".substr($source, $offset));
        }

        throw new RuntimeException('Cannot add the cross-origin asset locations: the application block has no charset or location directive.');
    }

    /**
     * `location = /robots.txt { access_log off; log_not_found off; }` without try_files lets nginx answer 404 when the
     * file does not exist. `error_page 404 /index.php` then runs the Laravel/Statamic robots.txt route, but the 404
     * status stays, so crawlers ignore the body. Falling back to index.php in try_files lets the application decide.
     */
    public function withApplicationFallbackForRobotsAndFavicon(): self
    {
        $location = '/^([ \t]*)(location\s*=\s*\/(?:robots\.txt|favicon\.ico)\s*\{)([^{}]*)\}/m';

        $source = (string) preg_replace_callback($location, function (array $match): string {
            [$whole, $indent, $opening, $body] = $match;

            if (str_contains((string) preg_replace('/#[^\n]*/', '', $body), 'try_files')) {
                return $whole;
            }

            $directive = 'try_files $uri /index.php?$query_string;';

            if (! str_contains($body, "\n")) {
                return $indent.$opening.rtrim($body).' '.$directive.' }';
            }

            return $indent.$opening.rtrim($body)."\n".$indent.'    '.$directive."\n".$indent.'}';
        }, $this->source);

        return new self($source);
    }

    /**
     * @param  array<string, string>  $replacements
     */
    public function withReplacements(array $replacements): self
    {
        return new self(strtr($this->source, $replacements));
    }

    /**
     * The block body with comments, quoted strings and nested blocks removed,
     * so only the server-level directives remain.
     */
    private function topLevelBody(): string
    {
        $source = $this->withoutComments();
        $start = strpos($source, '{');

        if ($start === false) {
            return '';
        }

        $body = '';
        $depth = 0;
        $quote = null;
        $length = strlen($source);

        for ($i = $start + 1; $i < $length; $i++) {
            $char = $source[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;

                continue;
            }

            if ($char === '$' && ($source[$i + 1] ?? '') === '{') {
                $end = strpos($source, '}', $i);
                $i = $end === false ? $length : $end;

                continue;
            }

            if ($char === '{') {
                $depth++;

                continue;
            }

            if ($char === '}') {
                if ($depth === 0) {
                    break;
                }

                $depth--;
                $body .= ' ';

                continue;
            }

            if ($depth === 0) {
                $body .= $char;
            }
        }

        return $body;
    }

    private function withoutComments(): string
    {
        return (string) preg_replace('/#[^\n]*/', '', $this->source);
    }
}
