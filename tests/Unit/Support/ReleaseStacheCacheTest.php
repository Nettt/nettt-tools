<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Cache;
use Nettt\NetttTools\NetttToolsServiceProvider;
use Nettt\NetttTools\Support\ReleaseStacheCache;

function envoyerReleasePath(): string
{
    return '/srv/www/sites/www.example.nl/releases/20261022105334';
}

function stacheConfiguration(array $items = []): Repository
{
    return new Repository(array_replace_recursive([
        'nettt-tools' => ['deployment' => ['per_release_stache' => true]],
        'statamic' => ['stache' => ['watcher' => true]],
    ], $items));
}

it('points the Stache of a Statamic release at a cache store inside that release', function (): void {
    $config = stacheConfiguration();

    ReleaseStacheCache::configure($config, envoyerReleasePath(), statamicIsInstalled: true);

    expect($config->get('statamic.stache.cache_store'))->toBe(ReleaseStacheCache::STORE)
        ->and($config->get('cache.stores.'.ReleaseStacheCache::STORE))->toBe([
            'driver' => 'file',
            'path' => envoyerReleasePath().'/bootstrap/cache/stache',
        ]);
});

it('gives two releases of the same site separate Stache directories', function (): void {
    $liveRelease = stacheConfiguration();
    $newRelease = stacheConfiguration();

    ReleaseStacheCache::configure($liveRelease, '/srv/www/sites/www.example.nl/releases/20261015082844', true);
    ReleaseStacheCache::configure($newRelease, envoyerReleasePath(), true);

    expect($liveRelease->get('cache.stores.'.ReleaseStacheCache::STORE.'.path'))
        ->not->toBe($newRelease->get('cache.stores.'.ReleaseStacheCache::STORE.'.path'));
});

it('leaves the Stache in the shared cache outside an Envoyer release', function (string $basePath): void {
    $config = stacheConfiguration();

    ReleaseStacheCache::configure($config, $basePath, statamicIsInstalled: true);

    expect($config->get('statamic.stache.cache_store'))->toBeNull()
        ->and($config->has('cache.stores.'.ReleaseStacheCache::STORE))->toBeFalse();
})->with([
    'local Herd site' => '/Users/kevin/Herd/statamicstarter',
    'site without Envoyer' => '/srv/www/sites/www.example.nl',
    'releases directory itself' => '/srv/www/sites/www.example.nl/releases',
    'non-timestamp release name' => '/srv/www/sites/www.example.nl/releases/latest',
]);

it('leaves Laravel projects without Statamic untouched', function (): void {
    $config = stacheConfiguration();

    ReleaseStacheCache::configure($config, envoyerReleasePath(), statamicIsInstalled: false);

    expect($config->get('statamic.stache.cache_store'))->toBeNull()
        ->and($config->has('cache.stores.'.ReleaseStacheCache::STORE))->toBeFalse();
});

it('keeps a Stache cache store the project chose itself', function (): void {
    $config = stacheConfiguration(['statamic' => ['stache' => ['cache_store' => 'redis']]]);

    ReleaseStacheCache::configure($config, envoyerReleasePath(), statamicIsInstalled: true);

    expect($config->get('statamic.stache.cache_store'))->toBe('redis')
        ->and($config->has('cache.stores.'.ReleaseStacheCache::STORE))->toBeFalse();
});

it('can be switched off per site', function (mixed $switchedOff): void {
    $config = stacheConfiguration(['nettt-tools' => ['deployment' => ['per_release_stache' => $switchedOff]]]);

    ReleaseStacheCache::configure($config, envoyerReleasePath(), statamicIsInstalled: true);

    expect($config->get('statamic.stache.cache_store'))->toBeNull();
})->with([false, 'false', '0']);

it('defines a cache store Laravel can resolve to the release directory', function (): void {
    $releasePath = sys_get_temp_dir().'/nettt-tools-site-'.bin2hex(random_bytes(6)).'/releases/20261022105334';

    ReleaseStacheCache::configure(config(), $releasePath, statamicIsInstalled: true);

    expect(Cache::store(config('statamic.stache.cache_store'))->getStore()->getDirectory())
        ->toBe($releasePath.'/bootstrap/cache/stache');
});

it('does not touch the Stache configuration when the package boots outside a release', function (): void {
    $provider = new NetttToolsServiceProvider(app());

    (new ReflectionMethod($provider, 'configureReleaseStacheCache'))->invoke($provider);

    expect(config('statamic.stache.cache_store'))->toBeNull()
        ->and(config()->has('cache.stores.'.ReleaseStacheCache::STORE))->toBeFalse();
});

it('enables the per-release Stache by default', function (): void {
    expect(config('nettt-tools.deployment.per_release_stache'))->toBeTrue();
});
