<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Support\Facades\File;

use function Laravel\Prompts\info;

final class ComposerScripts
{
    private const NETTT_UPDATE_HOOK = '@php artisan nettt:update --ansi || true';

    /**
     * Ensure the nettt:update hook is registered in composer.json post-update-cmd.
     */
    public static function ensureUpdateHookInstalled(): void
    {
        $composer = self::readComposerJson();

        if ($composer === null) {
            return;
        }

        if (! isset($composer['scripts']['post-update-cmd'])) {
            $composer['scripts']['post-update-cmd'] = [];
        }

        if (in_array(self::NETTT_UPDATE_HOOK, $composer['scripts']['post-update-cmd'])) {
            return;
        }

        $composer['scripts']['post-update-cmd'][] = self::NETTT_UPDATE_HOOK;
        self::writeComposerJson($composer);
        info('Added nettt:update to composer post-update-cmd');
    }

    /**
     * Check if a specific command is already in the post-update-cmd scripts.
     */
    public static function hasPostUpdateHook(string $needle): bool
    {
        $composer = self::readComposerJson();

        if ($composer === null) {
            return false;
        }

        $scripts = $composer['scripts']['post-update-cmd'] ?? [];

        return collect($scripts)->contains(fn (string $script): bool => str_contains($script, $needle));
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function readComposerJson(): ?array
    {
        $path = base_path('composer.json');

        if (! File::exists($path)) {
            return null;
        }

        $composer = json_decode(File::get($path), true);

        return is_array($composer) ? $composer : null;
    }

    /**
     * @param  array<string, mixed>  $composer
     */
    private static function writeComposerJson(array $composer): void
    {
        File::put(
            base_path('composer.json'),
            json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n"
        );
    }
}
