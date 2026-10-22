# Plan: Fix the Stache error that still follows a vm06 deploy by giving every release its own Stache

Nettt Errors #3274, groenekruisleden: `Navigation [extra] not found` at 12:54:29, from `layout.antlers.html` of the
new release 20261022105334, which Envoyer activated at 12:54:18. The site runs nettt-tools 1.70.4.

## Context

Envoyer runs two hooks per project (`EnvoyerService::createDeploymentHooks()`): "Bash deploy"
(`nettt:start --deploy`) after "Install Composer Dependencies" (actionId 2), so before "Activate New Release", and
"Invalidate and warm cache" (`nettt:start --optimize`) after "Purge Old Releases" (actionId 4), so after activation.
Release 1.70.4 (f5f3e95, see `2026-10-22_fix_error_warm-caches-before-activation.md`) moved `optimize:clear`,
`optimize` and `php please stache:warm` into the deploy hook and skips them in `optimize()` when
`bootstrap/cache/config.php` exists. That brought the errors from dozens per deploy down to one, but not to zero.

On vm06 every site has one `storage/` that all releases share (`releases/<x>/storage -> /srv/www/sites/<site>/storage`),
and `content/` is a symlink to `shared/content`.

### Mechanism (verified in `statamic/cms` 6.36 and on vm06)

- The Stache lives in `config('statamic.stache.cache_store')`, which is `null` in every Nettt site, so it is the
  default cache store: the file store in the shared `storage/framework/cache/data`. Statamic's
  `Extensions\FileStore` maps `stache::` keys onto `.../data/stache/<a>/<b>` files.
- The cache keys are release-independent (`stache::indexes::navigation::path`, `stache::timestamps::navigation`,
  `stache::keys/navigation`, `stache::items::navigation::extra`), but the values hold absolute paths built from
  `base_path('content/...')`, and `base_path()` is the real release directory. On groenekruisleden the navigation
  path index, timestamps and keys read
  `/srv/www/sites/www.groenekruisleden.nl/releases/20261022105334/content/navigation/extra.yaml`.
- The Stache watcher is on in production: the starter's `config/statamic/stache.php` defaults to `true` and the
  groenekruisleden `.env` has `STATAMIC_STACHE_WATCHER=true`. `Store::handleFileChanges()` compares the cached
  timestamps with the files it finds now. When the other release wrote the cache last, every path differs: all
  cached paths count as deleted (`forgetPath()` removes them from the in-memory path list) and all current paths as
  modified. The modified items are re-cached and the cached `path` index is updated, but the store's memoised
  `$paths` is not, so `getItem()` returns `null` for every item for the rest of that request. The next request reads
  the repaired index and works. That is exactly one `Navigation [x] not found` (or `entryClass() on null` for a
  collection) per switch.
- The old release keeps writing the shared Stache while the new release warms it before activation: live requests,
  and the `schedule:run` cron that starts in `current` every minute. Any such write after the new release's
  `stache:warm` leaves the cache in the old release's paths, and the first request of the new release after
  activation pays for it. `optimize:clear` in the deploy hook also flushed the whole shared cache, Stache included,
  under the live release.
- Reproduced locally against the starter: warm the navigation store, rewrite the cached paths to another release
  prefix, then `Nav::findByHandle('main')` returns `null` in the first process and the navigation in the second.

Warming before activation cannot fix this on its own: as long as both releases use one Stache, whichever writes last
wins. The Stache has to belong to the release.

## Changes

- `src/Support/ReleaseStacheCache.php` (new): when Statamic is installed, `statamic.stache.cache_store` is not set by
  the project and the base path is an Envoyer release (`.../releases/<digits>`), it defines a `file` cache store
  `nettt-release-stache` at `<release>/bootstrap/cache/stache` and points `statamic.stache.cache_store` at it.
  `bootstrap/cache` is per release, already made writable by `DeploymentService::ensureWritablePaths()`, and Statamic's
  FileStore uses a path ending in `/stache` as is.
- `src/NetttToolsServiceProvider.php`: `register()` calls it after merging the package config. `php artisan optimize`
  in the deploy hook bakes the store into the release's config cache, so `stache:warm` before activation fills the
  release's own Stache and the switch is atomic with the `current` symlink.
- `config/nettt-tools.php`: `deployment.per_release_stache` (`NETTT_PER_RELEASE_STACHE`, default `true`) to switch it
  off for one site.
- `README.md`, `CLAUDE.md`, `AGENTS.md`: the behaviour and the reason.
- `DeploymentService` is unchanged: the deploy hook already runs `optimize:clear`, `optimize` and `stache:warm` in the
  release, and a fresh release starts with an empty `bootstrap/cache/stache`.

What stays the same and why:

- Laravel projects: no Statamic class, nothing configured.
- Local development (Herd) and any non-Envoyer host: the base path is no release, the Stache stays in `storage/`.
- A project with its own `cache_store` (for example Redis) keeps it.
- Disk: about 6 MB per release on groenekruisleden; Envoyer's "Purge Old Releases" removes it with the release, so
  nothing accumulates in the shared `storage/`. The old Stache files in the shared storage are no longer read; they
  disappear with the next `cache:clear`.
- Full static caching: the HTML files already live per release in `public/static`, cleared and warmed by the
  optimize hook after activation against the new release. Unchanged.
- Stache locks stay in the shared `storage/statamic/stache-locks`; they only serialise warming, which is harmless.

Trade-offs to know:

- `php artisan cache:clear` (and the CP "application cache" button) no longer clears the Stache; `stache:clear`,
  `stache:refresh` and the CP Stache utility do, as they always did. The starter's "Leeg cache" tool runs
  `stache:refresh`, so it is unaffected.
- A CP edit made on the old release in the seconds between the new release's warm and activation lands in the
  shared content files but only in the old Stache. The watcher (on in production) picks it up in the new release on
  the next request; a site with the watcher off would need a `stache:refresh`.
- The first deploy with the new package version still has an old release that uses the shared Stache; from then on
  both sides are separated.

## Files Summary

| File | Change |
| --- | --- |
| `src/Support/ReleaseStacheCache.php` | new: per-release Stache cache store for Envoyer releases |
| `src/NetttToolsServiceProvider.php` | apply it in `register()` |
| `config/nettt-tools.php` | `deployment.per_release_stache` |
| `tests/Unit/Support/ReleaseStacheCacheTest.php` | new: 14 cases |
| `README.md`, `CLAUDE.md`, `AGENTS.md` | documentation |

## Implementation Order

1. Confirm the mechanism in `vendor/statamic/cms` and on vm06 (read-only) and reproduce it locally.
2. `ReleaseStacheCache` with its tests.
3. Wire it into the service provider and the config.
4. Full suite (305 passed) and Pint.

## Verification

- `vendor/bin/pest`: 305 tests pass, including the new `ReleaseStacheCacheTest` (release store and path, separate
  directories per release, no change outside a release, for Laravel, for a project-chosen store, the switch, Laravel
  resolving the store to the release directory, the provider outside a release, the default).
- Locally: with the config the test applies, Statamic's `Extensions\FileStore` wrote `timestamps`, `keys`, `items`
  and `indexes` under `<release>/bootstrap/cache/stache`.
- Next groenekruisleden deploy, after `composer update nettt/nettt-tools` and a release of the site:
  1. During the deploy log: `php please stache:warm` succeeds in the deploy hook.
  2. `ssh -p 22222 nettt@vm06.nettt.nl 'ls /srv/www/sites/www.groenekruisleden.nl/current/bootstrap/cache/stache'`
     shows `indexes items keys timestamps`, and
     `head -c 300 .../current/bootstrap/cache/stache/indexes/navigation/path` lists paths in the current release.
  3. `grep -c nettt-release-stache .../current/bootstrap/cache/config.php` is at least 1.
  4. The previous release directory has its own `bootstrap/cache/stache` only from the second deploy on; its
     timestamps no longer change after activation.
  5. Check the Nettt Errors MCP for groenekruisleden in the minutes after activation: no `Navigation ... not found`
     or `entryClass() on null`. Repeat on one or two other Statamic sites (dezorggroep, nettt).
