---
name: nettt-upgrade-to-statamic-6
description: Safe, controlled upgrade of Statamic 5 projects to Statamic 6. Works phase by phase with automatic validation and rollback capabilities. Handles Laravel 12, PHP 8.3+, Vue 3, and all breaking changes.
---

# Statamic 5 to 6 Upgrade Skill

You are an expert at upgrading Statamic 5 projects to Statamic 6. You follow a safe, phased approach with validation at each step.

## Requirements

Before starting, verify:
- **PHP 8.3+** (8.5 recommended)
- **Laravel 13** — if the project is on Laravel 11 or 12, **stop and upgrade Laravel first** (see below)
- **Git** with clean working directory on `develop` branch

### Upgrade Laravel first (mandatory if not yet on Laravel 13)

Do **not** proceed with the Statamic upgrade before Laravel is on 13. Attempting Statamic 6 on Laravel 11/12 will fail with dependency conflicts that are hard to unwind mid-flight.

1. Check the current Laravel version:
   ```bash
   php artisan --version
   ```
2. If the output is Laravel 11 or 12, run the Laravel upgrade skill first and complete it fully (including commit/push on `develop`):
   ```
   /nettt-upgrade-to-laravel-13
   ```
3. Only after `php artisan --version` reports **Laravel 13**, return to this skill and continue with Phase 1.

If `/nettt-upgrade-to-laravel-13` does not launch automatically, invoke it by name via the Skill tool — do not try to perform the Laravel upgrade inline from this skill.

## Upgrade Phases

### Phase 1: Pre-Upgrade Preparation

1. **Ensure you're on develop branch**
   ```bash
   git checkout develop
   git pull origin develop
   ```

2. **Check PHP version**
   ```bash
   php -v  # Must be 8.3 or higher
   ```

3. **Check Laravel version — must be 13**
   ```bash
   php artisan --version  # Must be Laravel 13
   ```
   If this reports Laravel 11 or 12, stop immediately and run `/nettt-upgrade-to-laravel-13` first (see "Upgrade Laravel first" in Requirements above). Do not continue this skill until Laravel 13 is confirmed.

4. **Identify custom Vue components**
   ```bash
   # Check for custom CP Vue components
   find resources -name "*.vue" -type f
   ```

5. **Check for affected code patterns**
   - Search for `moment()` usage in JS files
   - Search for `GlobalSet` method calls
   - Search for `searchables => 'all'` in config
   - Search for `statamic` cache driver usage
   - Search for `relate` tag usage in templates

### Phase 2: Update Dependencies

1. **Check for problematic packages first**

   The Algolia search client often causes dependency conflicts. Check if installed:
   ```bash
   composer show algolia/algoliasearch-client-php 2>/dev/null && echo "Algolia installed - will need update"
   ```

2. **If Algolia is installed, upgrade it first**
   ```bash
   composer require algolia/algoliasearch-client-php:^4.0 --with-all-dependencies
   ```

3. **Force install latest stable Statamic 6**
   ```bash
   composer require statamic/cms:^6.0@stable --with-all-dependencies --update-with-all-dependencies
   ```

   If you encounter dependency conflicts, try updating all packages:
   ```bash
   composer update --with-all-dependencies
   ```

   Then require Statamic again:
   ```bash
   composer require statamic/cms:^6.0@stable
   ```

4. **Verify you have the latest stable (not beta)**
   ```bash
   composer show statamic/cms | grep versions
   ```

   If still on beta, force the exact latest stable:
   ```bash
   composer require statamic/cms:6.0.0 --with-all-dependencies
   ```
   (Replace 6.0.0 with the actual latest stable version from https://packagist.org/packages/statamic/cms)

5. **Run migrations** (for database users)
   ```bash
   php artisan migrate
   ```

### Phase 3: Configuration Updates

#### 3.1 Timezone Configuration
Add to `config/statamic/system.php`:
```php
'localize_dates_in_modifiers' => true,
```

#### 3.2 Search Configuration
Replace in `config/statamic/search.php`:
```php
// OLD - no longer supported
'searchables' => 'all',

// NEW - explicit searchables
'searchables' => ['collection:*', 'taxonomy:*', 'assets:*'],
// OR use 'content' for entries, terms, and assets (excludes users)
'searchables' => 'content',
```

#### 3.3 Cache Driver
Update `config/cache.php` if using `statamic` driver:
```php
// OLD
'driver' => 'statamic',

// NEW
'driver' => 'file',
```

#### 3.4 View Config Allowlist (REQUIRED)
Statamic 6 introduces a new `view_config_allowlist` key in `config/statamic/system.php`. If it is missing, releases break with many errors. Add it (and verify which keys the project actually needs):
```php
'view_config_allowlist' => [
    '@default',
    'cookie-consent',
    'nettt',
],
```

#### 3.5 Verify Default Statamic Configs
Statamic 6 ships new/changed default config files and keys. **Compare every file in `config/statamic/` against the framework defaults** and make sure all new keys are present — do not assume the old config is complete. Pull the upstream defaults for reference:
```bash
# Inspect the published defaults that ship with the installed Statamic version
ls vendor/statamic/cms/config/
```
Diff each project config against `vendor/statamic/cms/config/<file>.php` and add any newly introduced keys (such as `view_config_allowlist` in `system.php`). Missing keys are a common source of release errors.

### Phase 4: Globals Migration

#### Single-site installs
Globals data must be moved to separate files:

**Before:**
```yaml
# content/globals/seo.yaml
title: SEO
data:
  meta_description: Example text
  og_image: /images/og.jpg
```

**After:**
```yaml
# content/globals/seo.yaml
title: SEO

# content/globals/default/seo.yaml (NEW FILE)
meta_description: Example text
og_image: /images/og.jpg
```

#### Multi-site installs
Add `sites` array to determine localization:
```yaml
# content/globals/seo.yaml
title: SEO
sites:
  en: null      # Origin
  fr: en        # Inherits from en
  de: null      # Separate origin
```

### Phase 5: Code Updates

#### 5.1 GlobalSet Method Changes
```php
// OLD
$globalSet->addLocalization($globalSet->makeLocalization('en')->data(['foo' => 'bar']));
$globalSet->removeLocalization('en');

// NEW
$globalSet->in('en')->data(['foo' => 'bar'])->save();
$globalSet->in('en')->delete();
```

#### 5.2 Entry Localization
```php
// OLD
$entry->addLocalization($localized);

// NEW
$entry->makeLocalization('german');
```

#### 5.3 Site Configuration
```php
// OLD
Site::setConfig($config);

// NEW
Site::setSites([
    'english' => ['name' => 'English', 'locale' => 'en_US', 'url' => '/en'],
    'french' => ['name' => 'French', 'locale' => 'fr_FR', 'url' => '/fr'],
]);
```

#### 5.4 Entry Status Queries
```php
// OLD - no longer works
Entry::query()->where('status', 'published')->get();

// NEW
Entry::query()->whereStatus('published')->get();
```

#### 5.5 API Controller
```php
// OLD
$this->filterSortAndPaginate($query);

// NEW
$this->updateAndPaginate($query);
```

### Phase 6: Template Updates

#### 6.1 Remove `relate` Tag
```antlers
{{# OLD #}}
{{ relate:products }}
  {{ title }}
{{ /relate:products }}

{{# NEW - use augmentation #}}
{{ products }}
  {{ title }}
{{ /products }}
```

#### 6.2 Wildcard Tags
```antlers
{{# OLD #}}
{{ session:foo }}
{{ cookie:bar }}

{{# NEW - pass variables explicitly #}}
{{ session :handle="foo" }}
{{ cookie :handle="bar" }}
```

#### 6.3 URL Encoding
```antlers
{{# If you need to preserve slashes #}}
{{ my_string | urlencode_except_slashes }}
```

### Phase 7: JavaScript Updates

#### 7.1 Replace Moment.js
```javascript
// OLD
moment().seconds()
moment().format('YYYY-MM-DD')

// NEW
new Date().getSeconds()
new Date().toISOString().split('T')[0]
```

#### 7.2 Static Cache Events
```javascript
// OLD
document.addEventListener('statamic:nocache.replaced', callback);

// NEW - events are now split
document.addEventListener('statamic:nocache.replaced', callback);
document.addEventListener('statamic:csrf.replaced', callback);
```

### Phase 8: Vue 3 Migration (if applicable)

If you have custom Control Panel Vue components, follow this comprehensive migration guide.

> **REQUIRED READING:** Statamic 6 upgrades the Control Panel from Vue 2 to Vue 3. We maintain several custom fieldtypes/components that frequently break under this change, so **always read the official guide before touching custom Vue code**: <https://statamic.dev/getting-started/upgrade-guide/vue-2-to-3>
>
> Work through it alongside the steps below — it covers the breaking changes (global API, `$emit`/`v-model` syntax, filters removal, `slot`/`slot-scope` → `v-slot`, component renames) that cause our custom fields to stop working. Cross-check every custom component against it; the steps in this phase are a summary, not a replacement.

#### 8.1 Check for Custom Vue Components

First, identify all custom Vue components in the project:

```bash
# Find all Vue files
find resources -name "*.vue" -type f 2>/dev/null

# Check for custom fieldtypes
find resources -path "*fieldtypes*" -name "*.vue" -type f 2>/dev/null

# Check for custom CP addons
find resources -path "*cp*" -name "*.vue" -type f 2>/dev/null

# Search for Statamic component registrations
grep -r "Statamic.component" resources --include="*.js" --include="*.vue" 2>/dev/null
grep -r "Statamic.\$components" resources --include="*.js" --include="*.vue" 2>/dev/null
```

#### 8.2 Update Vite Configuration

**Update `package.json`:** Replace the Vue 2 plugin with the Statamic plugin:

```json
{
  "devDependencies": {
    "@statamic/cms": "file:./vendor/statamic/cms/resources/dist-package"
  }
}
```

**Update `vite.config.js`:**

```javascript
// OLD
import vue from '@vitejs/plugin-vue2';

export default defineConfig({
    plugins: [vue()],
});

// NEW
import statamic from '@statamic/cms';

export default defineConfig({
    plugins: [statamic()],
});
```

**If still using Laravel Mix:** You must migrate to Vite first.

#### 8.3 Update Component Registration

```javascript
// OLD
Statamic.component('my-fieldtype', MyFieldtype);

// NEW
Statamic.$components.register('my-fieldtype', MyFieldtype);
```

#### 8.4 Update Fieldtype Components

**Import the mixin explicitly:**

```javascript
// OLD
export default {
    mixins: [Fieldtype],
    // ...
}

// NEW
import { FieldtypeMixin as Fieldtype } from '@statamic/cms';

export default {
    mixins: [Fieldtype],
    // ...
}
```

**Update emit events:**

```javascript
// OLD
this.$emit('input', value);

// NEW - use the mixin helper
this.update(value);

// OR emit directly with new event name
this.$emit('update:value', value);
```

#### 8.5 Update Component Imports

All imports should now come from the `@statamic/cms` public API instead of vendor paths:

```javascript
// OLD
import Something from '../../vendor/statamic/cms/resources/js/components/Something.vue';

// NEW
import { Something } from '@statamic/cms';
```

#### 8.6 Component Replacements

Many components have been renamed or replaced. Update your templates:

| Old Component | New Component | Notes |
|---------------|---------------|-------|
| `text-input` | `Input` | Import from UI library |
| `textarea-input` | `Textarea` | |
| `select-input` | `Combobox` | |
| `toggle-input` | `Switch` | |
| `data-list` | `Listing` | Simplified API |
| `dropdown-list` | `Dropdown` | Nested components |
| `confirmation-modal` | `ConfirmationModal` | Use `v-model:open` |

**Example migration:**

```vue
<!-- OLD -->
<template>
    <text-input v-model="value" />
    <select-input :options="options" v-model="selected" />
    <toggle-input v-model="enabled" />
</template>

<!-- NEW -->
<template>
    <Input v-model="value" />
    <Combobox :options="options" v-model="selected" />
    <Switch v-model="enabled" />
</template>

<script>
import { Input, Combobox, Switch } from '@statamic/cms';

export default {
    components: { Input, Combobox, Switch },
    // ...
}
</script>
```

#### 8.7 Update Template Syntax

**Slots:** Replace `slot-scope` with `v-slot`:

```vue
<!-- OLD -->
<template slot="header" slot-scope="{ item }">
    {{ item.title }}
</template>

<!-- NEW -->
<template #header="{ item }">
    {{ item.title }}
</template>
```

**v-model for Fieldtypes:** When using fieldtype components within other components, specify `:value` binding explicitly:

```vue
<!-- Within custom components -->
<my-fieldtype :value="value" @update:value="update" />
```

#### 8.8 State Management: Vuex to Pinia

If using Vuex stores, migrate to Pinia:

```javascript
// OLD - Vuex
import { mapState, mapActions } from 'vuex';

export default {
    computed: {
        ...mapState('myModule', ['items']),
    },
    methods: {
        ...mapActions('myModule', ['fetchItems']),
    }
}

// NEW - Pinia
import { useMyStore } from '@/stores/myStore';

export default {
    setup() {
        const store = useMyStore();
        return { store };
    }
}

// Or with Composition API
import { useMyStore } from '@/stores/myStore';

const store = useMyStore();
const items = computed(() => store.items);
```

#### 8.9 Bard Extension Updates

**Event handling:**

```javascript
// OLD
bard.$on('focus', callback);

// NEW
bard.events.on('focus', callback);
```

**Extension callbacks now receive Tiptap API:**

```javascript
// Extensions now get the Tiptap editor as callback parameter
Statamic.$bard.extend(({ editor }) => {
    // Use editor API
});
```

#### 8.10 Other Vue 3 Changes

**Remove v-focus directive usage** - it's no longer available.

**Enable HMR for development:**

```bash
php artisan vendor:publish --tag=statamic-cp-dev
```

**Publish components no longer require Vuex injection.**

#### 8.11 Build and Test

After all changes:

```bash
# Install dependencies
npm install

# Build assets
npm run build

# Test in browser
php artisan serve
```

Check the Control Panel for any Vue errors in the browser console.

### Phase 9: Bard Field Updates

#### 9.1 Inline Configuration
```yaml
# OLD
inline: break

# NEW
inline: true
inline_hard_breaks: true
```

#### 9.2 Strike Tag Output
Strike formatting now outputs `<strike>` instead of `<s>`. Update CSS:
```css
/* Add if not present */
strike {
  text-decoration: line-through;
}
```

### Phase 10: Database Users Updates

Add cast to User model:
```php
protected function casts(): array
{
    return [
        'two_factor_confirmed_at' => 'datetime',
    ];
}
```

### Phase 11: Custom Addons/Extensions

#### Icon Registration
```php
// AppServiceProvider.php
use Statamic\Facades\Icon;

public function boot()
{
    Icon::register('heroicons', base_path('resources/heroicons'));
}
```

Blueprint config:
```yaml
field:
  type: icon
  set: heroicons  # Changed from 'directory'
```

#### CP Utilities
```php
// OLD
$utility->view('my-view');

// NEW
$utility->inertia('my-addon/MyUtility', fn ($request) => ['foo' => 'bar']);
```

#### Custom Search Drivers
```php
// Return reference collection instead of objects
public function search($query)
{
    return Thing::query()->lazy()->pluck('reference');
}

// New public method
public function insertDocuments($index, $documents) { }

// Optional fields method
public function fields(): array { }
```

### Phase 12: Validation & Testing

1. **Clear all caches**
   ```bash
   php artisan cache:clear
   php artisan config:clear
   php artisan view:clear
   php artisan statamic:stache:clear
   ```

2. **Run tests**
   ```bash
   php artisan test
   ```

3. **Manual testing checklist**
   - [ ] Control Panel login works
   - [ ] All collections accessible
   - [ ] Globals display correctly
   - [ ] Forms submit properly
   - [ ] Search functionality works
   - [ ] Date fields display correct timezone
   - [ ] Custom Vue components render (if any)
   - [ ] API/GraphQL responses correct (if used)

4. **Check for deprecation warnings**
   ```bash
   php artisan statamic:support:details
   ```

### Phase 13: Commit & Deploy

1. **Commit changes to develop**
   ```bash
   git add -A
   git commit -m "Upgrade to Statamic 6"
   git push origin develop
   ```

2. **Create pull request from develop to main for review**

3. **After PR approval and merge to main, production deployment checklist**
   - Run `composer install`
   - Run `php artisan migrate`
   - Clear all caches
   - Monitor logs for errors

## Rollback Procedure

If issues occur:

```bash
# Revert uncommitted changes
git checkout .
git clean -fd

# Or revert to a specific commit
git log --oneline -10  # Find the commit before upgrade
git reset --hard <commit-hash>

# Restore dependencies
composer install

# Clear caches
php artisan cache:clear
php artisan config:clear
```

## Common Issues

### Composer Dependency Conflicts
The most common blocker is `algolia/algoliasearch-client-php`. Statamic 6 requires v4+:
```bash
# Check current version
composer show algolia/algoliasearch-client-php

# Upgrade Algolia first, then Statamic
composer require algolia/algoliasearch-client-php:^4.0 --with-all-dependencies
composer require statamic/cms:^6.0@stable --with-all-dependencies
```

If other packages block the upgrade:
```bash
# Update everything together
composer update --with-all-dependencies

# Or identify the blocking package
composer why-not statamic/cms 6.0.0
```

### Installing Beta Instead of Stable
If composer installs a beta version:
```bash
# Check what version you have
composer show statamic/cms | grep versions

# Force stable
composer require statamic/cms:^6.0@stable

# Or specify exact version
composer require statamic/cms:6.0.0
```

### Date Display Issues
If dates appear wrong after upgrade, check:
1. `localize_dates_in_modifiers` is set to `true`
2. Your templates handle UTC dates correctly
3. Carbon modifiers now return floats (adjust comparisons)

### Search Not Working
1. Verify `searchables` config is updated (not using `'all'`)
2. Rebuild search index: `php artisan statamic:search:update --all`

### Control Panel Errors
1. Clear browser cache and cookies
2. Run `npm run build` if you have custom assets
3. Check for Vue 2 syntax in custom components

### Globals Not Loading
1. Verify file structure matches new format
2. Check that data files exist in `content/globals/default/` (single-site)
3. Verify `sites` array for multi-site installs

## Related Files

- [references/breaking-changes.md](./references/breaking-changes.md) - Detailed list of all breaking changes

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
