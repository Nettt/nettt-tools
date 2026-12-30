<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PhpUploadScanner
{
    public const EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'phar', 'phps', 'pht',
    ];

    /** @return array<int, string> */
    public static function refusedKeys(Request $request): array
    {
        $refused = array_filter(
            Arr::dot($request->files->all()),
            fn (mixed $file): bool => $file instanceof UploadedFile
                && self::hasPhpExtension($file->getClientOriginalName()),
        );

        return array_map(strval(...), array_keys($refused));
    }

    public static function hasPhpExtension(string $fileName): bool
    {
        $decoded = self::decode($fileName);

        foreach ([$fileName, $decoded, Str::ascii($decoded)] as $name) {
            foreach (explode('.', strtolower($name)) as $part) {
                if (in_array(trim($part), self::EXTENSIONS, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function decode(string $fileName): string
    {
        while (($decoded = urldecode($fileName)) !== $fileName) {
            $fileName = $decoded;
        }

        return $fileName;
    }
}
