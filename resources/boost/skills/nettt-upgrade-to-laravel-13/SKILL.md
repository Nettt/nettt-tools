---
name: nettt-upgrade-to-laravel-13
description: Safe, controlled upgrade of Laravel projects from Laravel 12 to Laravel 13 (PHP 8.3+, AI SDK, PreventRequestForgery, cache serialization, etc.). Works phase by phase with automatic validation and rollback capabilities.
---

# Laravel 13 Upgrade Skill

This skill performs controlled upgrades of Laravel 12 projects to Laravel 13. Each step is validated before proceeding to the next phase.

## Prerequisites

- Git repository with clean working directory
- Currently running Laravel 12.x
- PHP 8.3 or higher
- Composer installed
- NPM/Node installed
- Database access (for backup)

---

## Phase 0: Preparation & Validation

**CRITICAL: This phase must be 100% successful before proceeding.**

### 0.1 Check Git Status

```bash
git status
```

**Required result:** No uncommitted changes. If there are changes:
1. Ask user if they should be committed first
2. Or stash them: `git stash`

### 0.2 Create Upgrade Branch

```bash
git checkout -b upgrade/laravel-13-$(date +%Y%m%d)
```

### 0.3 Analyze Current State

Read and analyze the following files:

```bash
# Determine current versions
composer show laravel/framework | grep versions
composer show laravel/nova 2>/dev/null | grep versions
composer show livewire/livewire 2>/dev/null | grep versions
composer show filament/filament 2>/dev/null | grep versions

# Check PHP version
php -v

# View full dependency list
composer show --direct
```

Document in a table:
| Component | Current Version | Target Version |
|-----------|-----------------|----------------|
| PHP | x.x | >= 8.3 |
| Laravel | 12.x | 13.x |
| ... | ... | ... |

### 0.4 PHP Version Check

**Laravel 13 requires PHP 8.3+.** Verify:

```bash
php -v
```

If PHP < 8.3, **STOP** and inform the user they must upgrade PHP first.

### 0.5 Database Backup

**ALWAYS ASK USER for database credentials and confirmation!**

```bash
# MySQL
mysqldump -u [user] -p [database] > backup_$(date +%Y%m%d_%H%M%S).sql

# Or via Laravel
php artisan db:dump
```

### 0.6 Package Compatibility Check

Check ALL packages for compatibility with Laravel 13:

1. Visit packagist.org for each package
2. Check GitHub issues/releases
3. Document in a table which packages:
   - Are directly compatible
   - Need upgrade
   - Should be removed (native in new version)
   - Have no support (find alternative)

### 0.7 Preparation Checkpoint

Ask user for confirmation:
- [ ] Git branch created
- [ ] PHP 8.3+ confirmed
- [ ] Database backup made
- [ ] Package compatibility checked
- [ ] Upgrade plan confirmed

---

## Phase 1: Laravel Framework Upgrade

### 1.1 Update composer.json

**NOTE: ALWAYS work via Edit tool, never overwrite directly!**

Update the following packages to Laravel 13 compatible versions:

```json
{
  "require": {
    "php": "^8.3",
    "laravel/framework": "^13.0",
    "laravel/tinker": "^3.0"
  },
  "require-dev": {
    "phpunit/phpunit": "^12.0",
    "pestphp/pest": "^4.0"
  }
}
```

### 1.2 Composer Update

```bash
composer update --dry-run 2>&1 | head -100
```

**Analyze the dry-run output!** If there are conflicts:
1. Resolve conflicts
2. Repeat dry-run
3. Only proceed if dry-run is successful

```bash
composer update
```

### 1.3 Clear Caches

```bash
php artisan config:clear
php artisan cache:clear
php artisan view:clear
php artisan route:clear
```

### 1.4 Rebuild Assets

```bash
npm install
npm run build
```

### 1.5 Phase 1 Validation Checkpoint

**Run these checks:**

```bash
# Check if Laravel runs
php artisan --version

# Check routes
php artisan route:list 2>&1 | head -20

# Check configuration
php artisan config:show app 2>&1 | head -10
```

**ASK USER:**
- [ ] Homepage loads correctly (http test or browser check)
- [ ] No PHP errors in logs
- [ ] Basic functionality works

**On failure: Rollback to Phase 0**

---

## Phase 2: Breaking Changes - Security (High Impact)

### 2.1 CSRF Middleware Rename: VerifyCsrfToken to PreventRequestForgery

The `VerifyCsrfToken` middleware has been renamed to `PreventRequestForgery`.

**Find all references:**

```bash
grep -r "VerifyCsrfToken" app/ config/ routes/ tests/ --include="*.php"
grep -r "ValidateCsrfToken" app/ config/ routes/ tests/ --include="*.php"
```

**Per file, replace:**

```php
// OLD:
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
// or
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

// NEW:
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
```

**In bootstrap/app.php (middleware config):**

```php
// OLD:
->validateCsrfTokens(except: [
    'stripe/*',
    'webhook/*',
])

// NEW:
->preventRequestForgery(except: [
    'stripe/*',
    'webhook/*',
])
```

**In route definitions:**

```php
// OLD:
Route::post('/webhook')->withoutMiddleware([VerifyCsrfToken::class]);

// NEW:
Route::post('/webhook')->withoutMiddleware([PreventRequestForgery::class]);
```

**In tests:**

```php
// OLD:
$this->withoutMiddleware(VerifyCsrfToken::class);

// NEW:
$this->withoutMiddleware(PreventRequestForgery::class);
```

**Note:** Old aliases remain as deprecated but functional. Update anyway for future-proofing.

### 2.2 Phase 2 Validation Checkpoint

```bash
php artisan route:list 2>&1 | head -20
```

**ASK USER:**
- [ ] Forms still submit correctly (CSRF protection works)
- [ ] Webhook endpoints still accessible
- [ ] Tests pass

---

## Phase 3: Breaking Changes - Cache & Session (Medium Impact)

### 3.1 Add serializable_classes to config/cache.php

Laravel 13 introduces cache serialization security. Add to `config/cache.php`:

```php
/*
|--------------------------------------------------------------------------
| Serializable Classes
|--------------------------------------------------------------------------
|
| Controls which classes may be unserialized from cache. Set to false
| to prevent all object unserialization, or provide an array of
| allowed class names.
|
*/

'serializable_classes' => false,
```

**If the project stores PHP objects in cache, explicitly allow them:**

```php
'serializable_classes' => [
    App\Data\CachedDashboardStats::class,
    App\Support\CachedPricingSnapshot::class,
],
```

**Find potential object caching:**

```bash
grep -r "Cache::put\|Cache::forever\|Cache::remember" app/ --include="*.php" -A 2
```

### 3.2 Cache Prefix & Session Cookie Changes

Default cache prefixes and session cookie names have changed format:

```php
// Laravel 12: underscores
// myapp_cache_
// myapp_session

// Laravel 13: hyphens for cache, snake_case for session
// myapp-cache-
// myapp_session
```

**IMPORTANT:** To avoid invalidating existing sessions and cache, explicitly set in `.env`:

```bash
CACHE_PREFIX=your_current_prefix
SESSION_COOKIE=your_current_cookie_name
```

**Find current values:**

```bash
grep -E "CACHE_PREFIX|SESSION_COOKIE|REDIS_PREFIX" .env
php artisan tinker --execute="echo config('cache.prefix'); echo ' | '; echo config('session.cookie');"
```

If these are already explicitly set, no action needed.

### 3.3 Custom Cache Store: Add touch() Method

If the project has custom cache store implementations:

```bash
grep -r "implements Store" app/ --include="*.php"
grep -r "extends TaggableStore\|extends CacheStore" app/ --include="*.php"
```

Add the `touch()` method:

```php
public function touch($key, $seconds)
{
    // Extend TTL of existing cache item
}
```

### 3.4 Phase 3 Validation Checkpoint

```bash
php artisan tinker --execute="Cache::put('test', 'works', 60); echo Cache::get('test');"
```

**ASK USER:**
- [ ] Cache works correctly
- [ ] Sessions persist (login/logout works)
- [ ] No serialization errors in logs

---

## Phase 4: Breaking Changes - Eloquent & Database (Low Impact)

### 4.1 Model Boot Restriction

Models can no longer be instantiated during boot:

```bash
grep -r "new static\|new self" app/Models/ --include="*.php" -B 3 -A 1 | grep -A 4 "boot"
```

```php
// OLD - No longer allowed:
protected static function boot()
{
    parent::boot();
    (new static())->getTable(); // Throws LogicException
}

// NEW - Use deferred initialization:
protected static function boot()
{
    parent::boot();
    static::creating(function ($model) {
        // Access model properties here instead
    });
}
```

### 4.2 Polymorphic Pivot Table Names

If using polymorphic relations with inferred pivot table names, verify:

```bash
grep -r "morphToMany\|morphedByMany" app/Models/ --include="*.php"
```

Pivot table names are now pluralized. If relying on inferred names, explicitly define:

```php
class MyPivot extends Pivot
{
    protected $table = 'your_table_name';
}
```

### 4.3 MySQL DELETE with JOIN

If the project uses delete queries with joins + orderBy/limit:

```bash
grep -r "->delete()" app/ --include="*.php" -B 5 | grep -B 5 "join\|orderBy\|limit"
```

Laravel 13 now includes `ORDER BY` and `LIMIT` in `DELETE ... JOIN` queries. Test these on MySQL/MariaDB.

### 4.4 Container Nullable Injection

`Container::call()` now respects nullable defaults:

```php
// OLD: always resolved the dependency
$container->call(function (?Carbon $date = null) {
    return $date; // Returned Carbon instance
});

// NEW: respects null default
$container->call(function (?Carbon $date = null) {
    return $date; // Returns null if not bound
});
```

**Find potential issues:**

```bash
grep -r "function.*?\\$.*= null" app/ --include="*.php" | grep -i "carbon\|request\|service"
```

### 4.5 Phase 4 Validation Checkpoint

```bash
php artisan migrate:status
php artisan tinker --execute="echo App\Models\User::count();"
```

**ASK USER:**
- [ ] Database operations work correctly
- [ ] Model boot methods execute without errors
- [ ] No LogicException in logs

---

## Phase 5: Breaking Changes - Queue & Events (Low Impact)

### 5.1 JobAttempted Event Property Rename

```bash
grep -r "JobAttempted\|exceptionOccurred" app/ --include="*.php"
```

```php
// OLD:
$event->exceptionOccurred; // Boolean

// NEW:
$event->exception; // Throwable|null
```

### 5.2 QueueBusy Event Property Rename

```bash
grep -r "QueueBusy" app/ --include="*.php"
```

```php
// OLD:
$event->connection;

// NEW:
$event->connectionName;
```

### 5.3 Custom Queue Driver: New Methods

If the project has custom queue implementations:

```bash
grep -r "implements Queue\b" app/ --include="*.php"
```

Add these methods:

```php
public function pendingSize($queue = null);
public function delayedSize($queue = null);
public function reservedSize($queue = null);
public function creationTimeOfOldestPendingJob($queue = null);
```

### 5.4 Queued Notifications & Missing Models

`#[DeleteWhenMissingModels]` is now respected on notifications:

```bash
grep -r "DeleteWhenMissingModels\|deleteWhenMissingModels" app/Notifications/ --include="*.php"
```

### 5.5 Phase 5 Validation Checkpoint

```bash
php artisan queue:work --once 2>&1
```

**ASK USER:**
- [ ] Queue jobs process correctly
- [ ] Event listeners work
- [ ] No queue errors in logs

---

## Phase 6: Breaking Changes - Miscellaneous (Low Impact)

### 6.1 Routing: Domain Precedence

Routes with explicit domains now take priority over non-domain routes:

```bash
grep -r "Route::domain\|->domain(" routes/ --include="*.php"
```

If domain and non-domain routes overlap, review route matching.

### 6.2 Password Reset Notification Subject

The subject has changed from "Reset Password Notification" to "Reset your password":

```bash
grep -r "Reset Password Notification" tests/ resources/ --include="*.php" --include="*.blade.php"
```

Update any tests or custom translations that reference the old subject.

### 6.3 Pagination Bootstrap Views

View names changed:

```php
// OLD:
pagination::default
pagination::simple-default

// NEW:
pagination::bootstrap-3
pagination::simple-bootstrap-3
```

```bash
grep -r "pagination::default\|pagination::simple-default" app/ resources/ --include="*.php" --include="*.blade.php"
```

### 6.4 Js::from Unicode

`Js::from()` now uses `JSON_UNESCAPED_UNICODE` by default:

```bash
grep -r "Js::from" resources/ --include="*.blade.php" --include="*.php"
```

Accented characters like `cafe\u0301` will now render as `cafe`. Update test assertions if needed.

### 6.5 Manager Extend Callback Binding

`Manager::extend()` callbacks are now bound to the manager instance:

```bash
grep -r "::extend(" app/ --include="*.php"
```

If callbacks used `$this` referencing the service provider, refactor to use `use` keyword.

### 6.6 String Factory Reset in Tests

`Str::createUuidsUsing()` and `Str::createUlidsUsing()` now reset between test methods. Set in each test or `setUp()`:

```bash
grep -r "createUuidsUsing\|createUlidsUsing" tests/ --include="*.php"
```

### 6.7 Scheduling Deferral

Schedules from `ApplicationBuilder::withScheduling()` are now deferred until the Schedule service is resolved.

```bash
grep -r "withScheduling" bootstrap/ --include="*.php"
```

This should not affect most projects, but verify:

```bash
php artisan schedule:list
```

### 6.8 Contracts: New Methods

If implementing these contracts, add the required methods:

**Dispatcher contract:**
```php
public function dispatchAfterResponse($command, $handler = null);
```

**ResponseFactory contract:**
```php
public function eventStream(...);
```

**MustVerifyEmail contract:**
```php
public function markEmailAsUnverified();
```

```bash
grep -r "implements.*Dispatcher\|implements.*ResponseFactory\|implements.*MustVerifyEmail" app/ --include="*.php"
```

### 6.9 Phase 6 Validation Checkpoint

```bash
php artisan route:list 2>&1 | head -30
php artisan schedule:list
npm run build
```

**ASK USER:**
- [ ] Routing works as expected
- [ ] Password reset emails send correctly
- [ ] Pagination displays correctly
- [ ] Tests pass

---

## Phase 7: Configuration Updates

### 7.1 Compare Config Files

Check the Laravel 13 skeleton for config changes:

```bash
php artisan vendor:publish --tag=laravel-config --force --dry-run 2>&1
```

Key config files to review:
- `config/cache.php` (serializable_classes added)
- `config/session.php` (cookie name format)
- `config/app.php`

### 7.2 Update .env.example

Update `.env.example` with any new environment variables if needed.

### 7.3 Phase 7 Validation Checkpoint

```bash
php artisan config:clear
php artisan config:show cache 2>&1 | head -20
```

---

## Phase 8: Optional - New Features

These are optional features introduced in Laravel 13 that you may want to adopt.

### 8.1 Laravel AI SDK

First-party AI capabilities. Install separately:

```bash
composer require laravel/ai
```

### 8.2 Queue Routing by Class

Central job routing configuration:

```php
Queue::route(ProcessPodcast::class, connection: 'redis', queue: 'podcasts');
```

### 8.3 PHP Attribute Expansion

New attributes available for controllers, middleware, authorization, and jobs:

```php
#[Middleware('auth')]
#[Authorize('create', [Comment::class, 'post'])]
#[Tries(3)]
#[Backoff(30)]
#[Timeout(120)]
```

### 8.4 Vector/Semantic Search

Native vector query support with PostgreSQL + pgvector:

```php
$documents = DB::table('documents')
    ->whereVectorSimilarTo('embedding', 'Search query')
    ->limit(10)
    ->get();
```

### 8.5 Cache TTL Extension

Extend cache item TTL without re-storing:

```php
Cache::touch('key', 3600);
```

---

## Phase 9: Final Testing & Cleanup

### 9.1 Run Tests

```bash
php artisan test
# or
./vendor/bin/pest
```

### 9.2 Complete Test Checklist

Walk through with user:

- [ ] Homepage loads correctly
- [ ] Authentication works (login/logout)
- [ ] Admin panel works (Nova/Filament)
- [ ] Forms work (CSRF protection)
- [ ] API endpoints work
- [ ] Scheduled commands work
- [ ] Email notifications work
- [ ] Queue processing works
- [ ] Cache operations work

### 9.3 Dependencies Cleanup

```bash
composer outdated
npm outdated
```

### 9.4 Commit Changes

```bash
git add -A
git status
```

Create a detailed commit message:

```bash
git commit -m "Upgrade to Laravel 13

- Upgraded Laravel framework from 12.x to 13.x
- Upgraded PHP requirement to 8.3+
- Renamed VerifyCsrfToken to PreventRequestForgery
- Added cache serializable_classes configuration
- Pinned cache prefix and session cookie name
- Updated PHPUnit to ^12.0 / Pest to ^4.0
- Updated Tinker to ^3.0
- Addressed all breaking changes

Breaking changes addressed:
- CSRF middleware renamed
- Cache serialization security
- Container nullable injection behavior
- Queue event property renames"
```

---

## Rollback Strategy

On problems in any phase:

### Quick Rollback

```bash
git stash
git checkout develop
rm -rf vendor node_modules
composer install
npm install
php artisan config:clear
php artisan cache:clear
```

### Database Restore (if needed)

```bash
mysql -u [user] -p [database] < backup_YYYYMMDD.sql
```

### Full Reset

```bash
git checkout develop
git branch -D upgrade/laravel-13-YYYYMMDD
```

---

## Important Safety Rules

1. **NEVER** overwrite files directly - always use Edit tool
2. **ALWAYS** dry-run before composer update
3. **ALWAYS** database backup BEFORE you start
4. **ALWAYS** user confirmation at each checkpoint
5. **NEVER** proceed to next phase if current doesn't validate
6. **ALWAYS** git commits after each successful phase

---

## Related Files

- [references/breaking-changes.md](./references/breaking-changes.md) - Known breaking changes
- [templates/validation-checklist.md](./templates/validation-checklist.md) - Validation checklist template

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
