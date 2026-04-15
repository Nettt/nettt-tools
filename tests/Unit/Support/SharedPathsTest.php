<?php

declare(strict_types=1);

use Nettt\NetttTools\Support\SharedPaths;

it('exposes Statamic content paths', function () {
    $paths = SharedPaths::statamicContent();

    expect($paths)->toContain('content', 'users')
        ->toContain('resources/blueprints/forms', 'resources/forms', 'resources/users')
        ->toContain('storage/form_data', 'storage/forms');
});

it('exposes Statamic asset paths limited to media', function () {
    expect(SharedPaths::statamicAssets())->toBe(['public/assets']);
});

it('combined statamic() equals content + assets with no duplicates', function () {
    $combined = SharedPaths::statamic();

    $expected = array_values(array_unique(array_merge(
        SharedPaths::statamicContent(),
        SharedPaths::statamicAssets(),
    )));

    expect($combined)->toBe($expected);
});

it('does not leak assets into content', function () {
    expect(SharedPaths::statamicContent())->not->toContain('public/assets');
});

it('does not leak content into assets', function () {
    $overlap = array_intersect(SharedPaths::statamicContent(), SharedPaths::statamicAssets());

    expect($overlap)->toBeEmpty();
});

it('returns Laravel storage paths', function () {
    expect(SharedPaths::laravel())->toBe(['storage/app/public']);
});

it('merges configured paths with defaults', function () {
    config()->set('nettt-tools.shared.statamic_asset_paths', ['public/custom']);

    expect(SharedPaths::statamicAssets())
        ->toContain('public/assets', 'public/custom');
});
