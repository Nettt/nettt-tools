# Plan: Fix the errors every Statamic site throws in the minute after a vm06 deploy

Nettt Errors, across about fifteen sites (all within a minute or two after a release was activated):

- `Navigation [main|extra|primary] not found` / `Call to a member function entryClass() on null`: dezorggroep #3270
  #3271 #3165, ols2027 #3192 #3193, amwml #2900, cjgml #2901, starter #2726, reuzenoptochtroermond #2689,
  petersrubber #2864 #2831, nettt #2724 #2725, groenekruisleden #3081 #2885, goedvoorelkaar-leefconcept #3097,
  weareroermond #3000, limburgsekentekens #2908.
- `require(bootstrap/cache/routes-v7.php): Failed to open stream`: nettt #2739, groenekruisleden #2887,
  dezorggroep #2732.
- `The process "php please stache:warm" exceeded the timeout of 60 seconds`: limburgsekentekens #3196.
- Stache pointing at a purged release: dezorggroep #2785 (`stat failed for releases/20260918080602/content/...`).

## Context

Envoyer runs the `nettt:start --deploy` hook after "Install Composer Dependencies" (actionId 2) and the
`nettt:start --optimize` hook after "Purge Old Releases" (actionId 4), so after the release is live. `optimize()`
ran `optimize:clear`, `optimize` and `stache:warm` there. On vm06 `storage/` is one directory per site, shared by
all releases, so the Stache cache the live release reads was still the old one, with paths into a release that
"Purge Old Releases" had just removed, until `stache:warm` finished. `optimize:clear` deleted `routes-v7.php` under
requests that were already loading it. Confirmed on dezorggroep: release 08:41 activated, errors at 10:42 local,
on nettt-tools 1.70.3.

`runArtisanCommand()` set no timeout, so Symfony's 60-second default killed `stache:warm` on a large site.

## Changes

- `src/Services/DeploymentService.php`
  - New `rebuildApplicationCaches(ProjectType)`: `optimize:clear`, `optimize`, and for Statamic `stache:warm`.
  - `deployStatamic()` and `deployLaravel()` call it after the deployment tests, before Envoyer activates the
    release.
  - `optimize()` only rebuilds when `bootstrap/cache/config.php` is missing (an Envoyer project without the deploy
    hook); clearing and warming the static cache stay after activation, because `static:warm` requests the live site.
  - `runArtisanCommand()` uses `nettt-tools.deployment.artisan_timeout`.
- `config/nettt-tools.php`: `artisan_timeout` (`NETTT_DEPLOY_ARTISAN_TIMEOUT`, 900).
- `tests/Unit/Services/DeploymentServiceTest.php`: six cases for the timeout, the order, Laravel without Stache,
  both deploy hooks and the skip in `optimize()`.

## Files Summary

| File | Change |
| --- | --- |
| `src/Services/DeploymentService.php` | rebuild caches before activation, artisan timeout |
| `config/nettt-tools.php` | `artisan_timeout` |
| `tests/Unit/Services/DeploymentServiceTest.php` | regression tests |

## Implementation Order

1. Failing tests.
2. `rebuildApplicationCaches()`, call sites, skip in `optimize()`, timeout.
3. Full suite and Pint.

## Verification

- The six new tests failed before the change and pass after it; the full suite passes (291 tests).
- After a release and `composer update nettt/nettt-tools` on a site, deploy it and check the Nettt Errors MCP for
  that site in the following minutes: no `Navigation ... not found`, `entryClass() on null` or `routes-v7.php`.
- Risk to watch: `stache:warm` now writes the shared Stache cache while the previous release still serves; with the
  Stache watcher off in production that release only reads it.
