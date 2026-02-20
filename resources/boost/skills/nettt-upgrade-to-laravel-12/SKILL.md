---
name: nettt-upgrade-to-laravel-12
description: Safe, controlled upgrade of Laravel projects to the latest versions (Laravel 12, Nova 5, Livewire 4, Filament 5, Tailwind 4, etc.). Works phase by phase with automatic validation and rollback capabilities.
---

# Laravel Project Upgrade Skill

This skill performs controlled upgrades of Laravel projects. Each step is validated before proceeding to the next phase.

## Prerequisites

- Git repository with clean working directory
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
git checkout -b upgrade/laravel-12-$(date +%Y%m%d)
```

### 0.3 Analyze Current State

Read and analyze the following files:

```bash
# Determine current versions
composer show laravel/framework | grep versions
composer show laravel/nova 2>/dev/null | grep versions
composer show livewire/livewire 2>/dev/null | grep versions
composer show filament/filament 2>/dev/null | grep versions

# View full dependency list
composer show --direct
```

Document in a table:
| Component | Current Version | Target Version |
|-----------|-----------------|----------------|
| PHP | x.x | x.x |
| Laravel | x.x | 12.x |
| ... | ... | ... |

### 0.4 Database Backup

**ALWAYS ASK USER for database credentials and confirmation!**

```bash
# MySQL
mysqldump -u [user] -p [database] > backup_$(date +%Y%m%d_%H%M%S).sql

# Or via Laravel
php artisan db:dump
```

### 0.5 Package Compatibility Check

Check ALL packages for compatibility with target versions:

1. Visit packagist.org for each package
2. Check GitHub issues/releases
3. Document in a table which packages:
   - Are directly compatible
   - Need upgrade
   - Should be removed (native in new version)
   - Have no support (find alternative)

### 0.6 Preparation Checkpoint

Ask user for confirmation:
- [ ] Git branch created
- [ ] Database backup made
- [ ] Package compatibility checked
- [ ] Upgrade plan confirmed

---

## Phase 1: Laravel Framework Upgrade

### 1.1 Update composer.json

**NOTE: ALWAYS work via Edit tool, never overwrite directly!**

Update the following packages to Laravel 12 compatible versions:

```json
{
  "require": {
    "php": "^8.2",
    "laravel/framework": "^12.0",
    "laravel/jetstream": "^5.0",
    "laravel/sanctum": "^4.0",
    "laravel/telescope": "^5.0",
    "laravel/fortify": "^1.24",
    "spatie/laravel-medialibrary": "^11.0",
    "barryvdh/laravel-debugbar": "^3.14",
    "nunomaduro/collision": "^8.0",
    "nesbot/carbon": "^3.0"
  },
  "require-dev": {
    "phpunit/phpunit": "^11.0"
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

## Phase 1.5: Laravel 11/12 Slim Skeleton Migration

Laravel 11+ has a simplified application structure. This phase applies it.

### 1.5.1 Analyze Files

READ FIRST the following files to identify custom logic:

- `app/Console/Kernel.php` - Schedule commands
- `app/Http/Kernel.php` - Middleware configuration
- `app/Exceptions/Handler.php` - Exception handling

### 1.5.2 New bootstrap/app.php

**Create a new bootstrap/app.php with consolidated configuration:**

See [templates/bootstrap-app.php](./templates/bootstrap-app.php) for the template.

Adjust based on:
- Custom middleware from old Http/Kernel.php
- Exception handling from old Handler.php

### 1.5.3 Update routes/console.php

Move scheduled commands from Console/Kernel.php:

```php
<?php

use Illuminate\Support\Facades\Schedule;

// Schedule commands here
```

### 1.5.4 Create bootstrap/providers.php

```php
<?php

return [
    App\Providers\AppServiceProvider::class,
    // Add other required providers
];
```

### 1.5.5 Consolidate AppServiceProvider

Move observers and other boot logic from EventServiceProvider to AppServiceProvider.

### 1.5.6 Simplify config/app.php

Remove `providers` and `aliases` arrays (auto-discovery in Laravel 12).

### 1.5.7 Remove Old Files

**ONLY REMOVE after successful validation!**

Standard middleware (now in framework):
- `app/Http/Middleware/Authenticate.php`
- `app/Http/Middleware/EncryptCookies.php`
- `app/Http/Middleware/PreventRequestsDuringMaintenance.php`
- `app/Http/Middleware/RedirectIfAuthenticated.php`
- `app/Http/Middleware/TrimStrings.php`
- `app/Http/Middleware/TrustHosts.php`
- `app/Http/Middleware/TrustProxies.php`
- `app/Http/Middleware/ValidateSignature.php`
- `app/Http/Middleware/VerifyCsrfToken.php`

Kernels (logic moved):
- `app/Console/Kernel.php`
- `app/Http/Kernel.php`
- `app/Exceptions/Handler.php`

Service Providers (if empty or consolidated):
- `app/Providers/AuthServiceProvider.php`
- `app/Providers/BroadcastServiceProvider.php`
- `app/Providers/EventServiceProvider.php`
- `app/Providers/RouteServiceProvider.php`

### 1.5.8 Phase 1.5 Validation Checkpoint

```bash
php artisan config:clear
php artisan cache:clear
php artisan route:list 2>&1 | head -20
php artisan schedule:list
```

**ASK USER:**
- [ ] Application still starts
- [ ] Routes work
- [ ] Scheduled commands visible

---

## Phase 2: Nova 5 Upgrade (if applicable)

### 2.1 Package Updates

```json
{
  "require": {
    "laravel/nova": "^5.0",
    "whitecube/nova-flexible-content": "^2.0",
    "ebess/advanced-nova-media-library": "^5.0",
    "outl1ne/nova-settings": "^6.0",
    "outl1ne/nova-menu-builder": "^8.0",
    "outl1ne/nova-sortable": "^4.0"
  }
}
```

### 2.2 Remove eminiarts/nova-tabs

Nova 5 has native tabs/panels. Remove the package:

```bash
composer remove eminiarts/nova-tabs
```

### 2.3 Migrate Tabs to Panels

**Find all files using Tabs:**

```bash
grep -r "Eminiarts\\Tabs" app/Nova/ --include="*.php"
```

**Per file:**

```php
// OLD:
use Eminiarts\Tabs\Tab;
use Eminiarts\Tabs\Tabs;
use Eminiarts\Tabs\Traits\HasTabs;

class Resource extends NovaResource
{
    use HasTabs;

    public function fields(NovaRequest $request)
    {
        return [
            Tabs::make('Details', [
                Tab::make('General', [...]),
                Tab::make('Addresses', [...]),
            ])->withToolbar(),
        ];
    }
}

// NEW:
class Resource extends NovaResource
{
    public function fields(NovaRequest $request)
    {
        return [
            Panel::make('General', [...])->collapsable(),
            Panel::make('Addresses', [...])->collapsable(),
        ];
    }
}
```

### 2.4 Static Property to Method

Nova 5 requires methods instead of static properties:

```php
// OLD:
public static $clickAction = 'edit';

// NEW:
public static function clickAction(): string
{
    return 'edit';
}
```

**Find and replace:**

```bash
grep -r "public static \$clickAction" app/Nova/ --include="*.php"
```

### 2.5 nova-flexible-content v2.0 Migration

Check layout files in `app/Nova/Blocks/`:

```bash
ls -la app/Nova/Blocks/
```

Test each block type after upgrade.

### 2.6 Phase 2 Validation Checkpoint

```bash
php artisan nova:check-license
php artisan route:list --name=nova 2>&1 | head -20
```

**ASK USER to test in browser:**
- [ ] Nova admin loads (/nova)
- [ ] Resources are visible
- [ ] Create/Edit works
- [ ] Flexible content blocks work
- [ ] Media uploads work

---

## Phase 3: Livewire 4 Upgrade (if applicable)

### 3.1 Package Update

```json
{
  "require": {
    "livewire/livewire": "^4.0"
  }
}
```

### 3.2 Listeners to #[On()] Attributes

**Find all listeners:**

```bash
grep -r "protected \$listeners" app/Livewire/ --include="*.php"
```

**Per component:**

```php
// OLD:
protected $listeners = [
    'cartUpdated' => '$refresh',
];

// NEW:
use Livewire\Attributes\On;

#[On('cartUpdated')]
public function refreshCart(): void
{
    // Livewire refreshes automatically
}
```

### 3.3 JavaScript Event Names

```javascript
// OLD:
document.addEventListener('livewire:initialized', () => {

// NEW:
document.addEventListener('livewire:init', () => {
```

**Search in Blade files:**

```bash
grep -r "livewire:initialized" resources/views/ --include="*.blade.php"
```

### 3.4 Phase 3 Validation Checkpoint

**ASK USER to test:**
- [ ] Livewire components load
- [ ] Events trigger correctly
- [ ] Interactive elements work

---

## Phase 4: Filament 5 Upgrade (if applicable)

### 4.1 Package Update

```json
{
  "require": {
    "filament/filament": "^5.0"
  }
}
```

### 4.2 Breaking Changes Checklist

Check the Filament 5 upgrade guide for:
- Panel configuration changes
- Resource changes
- Form/Table component changes

### 4.3 Phase 4 Validation Checkpoint

**ASK USER:**
- [ ] Filament admin loads
- [ ] Resources work
- [ ] Forms/Tables function correctly

---

## Phase 5: Tailwind 4 Upgrade (if applicable)

### 5.1 Package Update

```bash
npm install tailwindcss@^4.0
```

### 5.2 Configuration Migration

Tailwind 4 has a new configuration format. See [templates/tailwind-v4.md](./templates/tailwind-v4.md).

### 5.3 Phase 5 Validation Checkpoint

```bash
npm run build
```

**ASK USER:**
- [ ] Styling correct
- [ ] No console errors

---

## Phase 6: Final Testing & Cleanup

### 6.1 Complete Test Checklist

Walk through with user:

- [ ] Homepage loads correctly
- [ ] Authentication works (login/logout)
- [ ] Admin panel works (Nova/Filament)
- [ ] Forms work
- [ ] API endpoints work
- [ ] Scheduled commands work
- [ ] Email notifications work

### 6.2 Dependencies Cleanup

```bash
composer outdated
npm outdated
```

### 6.3 Commit Changes

```bash
git add -A
git status
```

Create a detailed commit message:

```bash
git commit -m "Upgrade to Laravel 12 + Nova 5 + Livewire 4

- Upgraded Laravel framework from x.x to 12.x
- Migrated to slim skeleton structure
- Upgraded Nova from 4.x to 5.x
- Replaced eminiarts/nova-tabs with native Panels
- Upgraded Livewire from 3.x to 4.x
- Updated all compatible packages

Breaking changes addressed:
- Converted Tabs to Panels in Nova resources
- Migrated listeners to #[On()] attributes
- Updated bootstrap/app.php to new format"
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
git branch -D upgrade/laravel-12-YYYYMMDD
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

- [templates/bootstrap-app.php](./templates/bootstrap-app.php) - Laravel 12 bootstrap template
- [templates/tailwind-v4.md](./templates/tailwind-v4.md) - Tailwind 4 migration guide
- [references/breaking-changes.md](./references/breaking-changes.md) - Known breaking changes
