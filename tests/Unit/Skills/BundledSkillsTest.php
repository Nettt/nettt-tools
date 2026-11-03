<?php

declare(strict_types=1);

$skillFiles = glob(dirname(__DIR__, 3).'/resources/boost/skills/nettt-*/SKILL.md');

it('finds the Nettt-authored skills', function () use ($skillFiles) {
    expect($skillFiles)->not->toBeEmpty();
});

it('tells every Nettt skill to fix problems in the nettt-tools repository', function (string $file) {
    expect(file_get_contents($file))->toContain('## Keeping this skill up to date');
})->with(fn () => array_combine(
    array_map(fn (string $file): string => basename(dirname($file)), $skillFiles),
    $skillFiles,
));

it('keeps the directory name equal to the skill name', function (string $file) {
    expect(file_get_contents($file))->toContain('name: '.basename(dirname($file))."\n");
})->with(fn () => array_combine(
    array_map(fn (string $file): string => basename(dirname($file)), $skillFiles),
    $skillFiles,
));

it('ships no Blade files that Boost would render into the agent skill folders', function () {
    $skillsPath = dirname(__DIR__, 3).'/resources/boost/skills';

    $bladeFiles = collect(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($skillsPath, FilesystemIterator::SKIP_DOTS)))
        ->map(fn (SplFileInfo $file): string => $file->getPathname())
        ->filter(fn (string $path): bool => str_ends_with($path, '.blade.php'))
        ->map(fn (string $path): string => str_replace($skillsPath.'/', '', $path))
        ->values()
        ->all();

    expect($bladeFiles)->toBe([]);
});
