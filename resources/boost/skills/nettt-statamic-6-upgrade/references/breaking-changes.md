# Statamic 6 Breaking Changes Reference

Complete reference of all breaking changes organized by impact level.

## High Impact Changes

### PHP and Laravel Requirements

| Requirement | Statamic 5 | Statamic 6 |
|-------------|------------|------------|
| PHP Minimum | 8.1 | **8.3** |
| PHP Recommended | 8.2 | **8.5** |
| Laravel Minimum | 11 | **12** |

**Action Required:** Upgrade PHP and Laravel before upgrading Statamic.

---

### Vue 3 Migration

The Control Panel has been upgraded from Vue 2 to Vue 3.

**Affected:** Projects with custom Control Panel Vue components.

**Not Affected:** Projects without custom Vue code.

**Key Changes:**
- Global API changes (`Vue.component()` → `app.component()`)
- Lifecycle hook naming changes
- Filters removed (use methods instead)
- Event handling changes
- Composition API now available

#### Vite Configuration Changes

**Old (package.json):**
```json
{
  "devDependencies": {
    "@vitejs/plugin-vue2": "^2.0.0"
  }
}
```

**New (package.json):**
```json
{
  "devDependencies": {
    "@statamic/cms": "file:./vendor/statamic/cms/resources/dist-package"
  }
}
```

**Old (vite.config.js):**
```javascript
import vue from '@vitejs/plugin-vue2';
export default defineConfig({ plugins: [vue()] });
```

**New (vite.config.js):**
```javascript
import statamic from '@statamic/cms';
export default defineConfig({ plugins: [statamic()] });
```

**Note:** Laravel Mix is no longer supported. Migrate to Vite first.

#### Component Registration Changes

| Old | New |
|-----|-----|
| `Statamic.component('name', Component)` | `Statamic.$components.register('name', Component)` |

#### Fieldtype Mixin Changes

**Old:**
```javascript
export default {
    mixins: [Fieldtype],
}
```

**New:**
```javascript
import { FieldtypeMixin as Fieldtype } from '@statamic/cms';

export default {
    mixins: [Fieldtype],
}
```

#### Event Emit Changes

| Old | New |
|-----|-----|
| `this.$emit('input', value)` | `this.update(value)` or `this.$emit('update:value', value)` |

#### Component Name Changes

Many components have been renamed:

| Old Component | New Component | Notes |
|---------------|---------------|-------|
| `text-input` | `Input` | Import from `@statamic/cms` |
| `textarea-input` | `Textarea` | |
| `select-input` | `Combobox` | |
| `toggle-input` | `Switch` | |
| `data-list` | `Listing` | Simplified API |
| `dropdown-list` | `Dropdown` | Nested components |
| `confirmation-modal` | `ConfirmationModal` | Use `v-model:open` |

#### Import Path Changes

**Old:**
```javascript
import Something from '../../vendor/statamic/cms/resources/js/components/Something.vue';
```

**New:**
```javascript
import { Something } from '@statamic/cms';
```

#### Template Syntax Changes

| Old | New |
|-----|-----|
| `<template slot="name" slot-scope="{ item }">` | `<template #name="{ item }">` |
| `v-focus` directive | Removed (no replacement) |

#### State Management: Vuex → Pinia

Vuex has been replaced with Pinia. Update store usage:

**Old:**
```javascript
import { mapState, mapActions } from 'vuex';

export default {
    computed: { ...mapState('module', ['items']) },
    methods: { ...mapActions('module', ['fetch']) }
}
```

**New:**
```javascript
import { useMyStore } from '@/stores/myStore';

export default {
    setup() {
        const store = useMyStore();
        return { store };
    }
}
```

#### Bard Extension Changes

| Old | New |
|-----|-----|
| `bard.$on('event', callback)` | `bard.events.on('event', callback)` |

Extensions now receive Tiptap API as callback parameter:
```javascript
Statamic.$bard.extend(({ editor }) => { /* use editor */ });
```

---

### Timezone Handling

Dates are now converted to UTC at runtime for localization.

**Before:**
```
Carbon { 2025-03-06 22:00 America/New_York }
```

**After:**
```
Carbon { 2025-03-07 03:00 UTC }
```

**API/GraphQL:** Now return dates in UTC format.

**Control Panel:** Displays dates in user's OS timezone.

**Required Config:**
```php
// config/statamic/system.php
'localize_dates_in_modifiers' => true,
```

---

## Medium Impact Changes

### Carbon 3 Upgrade

Carbon 2.x support has ended. All projects require Carbon 3.x.

**Breaking Change:** Time-ago modifiers now return floats:

| Modifier | Old Return | New Return |
|----------|------------|------------|
| `months_ago` | integer | float |
| `weeks_ago` | integer | float |
| `days_ago` | integer | float |
| `hours_ago` | integer | float |
| `minutes_ago` | integer | float |
| `seconds_ago` | integer | float |

**Template Impact:** Comparisons with past timestamps now produce negative numbers.

---

### Globals Restructuring

#### Single-Site Installs

Data must be moved to separate files:

**Old Structure:**
```
content/globals/
├── seo.yaml          # Contains both title and data
└── social.yaml
```

**New Structure:**
```
content/globals/
├── seo.yaml          # Contains only title
├── social.yaml
└── default/
    ├── seo.yaml      # Contains only data
    └── social.yaml
```

#### Multi-Site Installs

Add `sites` array to global set files:

```yaml
title: SEO
sites:
  en: null      # Origin site
  fr: en        # Inherits from en
  de: null      # Separate origin
```

#### Removed Methods

| Old Method | New Method |
|------------|------------|
| `$globalSet->addLocalization()` | `$globalSet->in('en')->data(['foo' => 'bar'])->save()` |
| `$globalSet->removeLocalization('en')` | `$globalSet->in('en')->delete()` |

#### Event Changes

| Old Event | New Event |
|-----------|-----------|
| Global set events | `GlobalVariablesSaving` |
| | `GlobalVariablesCreated` |
| | `GlobalVariablesSaved` |

---

### Search Configuration

The `'searchables' => 'all'` option has been removed.

**Old:**
```php
'searchables' => 'all',
```

**New Options:**

```php
// Explicit searchables
'searchables' => ['collection:blog', 'taxonomy:categories', 'assets:*'],

// All content (entries, terms, assets - excludes users)
'searchables' => 'content',

// All collections
'searchables' => ['collection:*'],
```

---

### Breadcrumbs Refactor

Breadcrumbs now generate from Control Panel navigation.

**Remove:**
- `Breadcrumb` class usage
- `<breadcrumbs>` Vue component references
- Manual breadcrumb handling

---

### Starter Kits Export

The `export_as` option has been removed.

**New:** Use the `package` folder convention for multi-file management.

---

### Custom Icon Registration

**Old:**
```yaml
field:
  type: icon
  directory: heroicons
```

**New:**
```php
// AppServiceProvider.php
Icon::register('heroicons', base_path('resources/heroicons'));
```

```yaml
field:
  type: icon
  set: heroicons
```

---

### Bard Field Inline Configuration

**Old:**
```yaml
inline: break
```

**New:**
```yaml
inline: true
inline_hard_breaks: true
```

---

### Control Panel Pages and Utilities

Custom CP pages should migrate to Vue with Inertia.js for SPA-style transitions.

**Utilities:**

```php
// Old
$utility->view('my-view');

// New
$utility->inertia('my-addon/MyUtility', fn ($request) => ['foo' => 'bar']);
```

---

## Low Impact Changes

### Database Users

Run migrations for 2FA and passkey support:
```bash
php artisan migrate
```

Add cast to User model:
```php
protected function casts(): array
{
    return [
        'two_factor_confirmed_at' => 'datetime',
    ];
}
```

---

### Moment.js Removal

Replace all `moment()` calls with native JavaScript:

| Moment.js | Native JavaScript |
|-----------|-------------------|
| `moment().seconds()` | `new Date().getSeconds()` |
| `moment().format('YYYY-MM-DD')` | `new Date().toISOString().split('T')[0]` |
| `moment().add(1, 'days')` | `new Date(Date.now() + 86400000)` |

---

### Glide 3 Update

Statamic now uses Glide 3 with `intervention/image` 3.x.

**Affected:** Custom image manipulators require updates per Glide 3 changelog.

---

### Algolia Package

Requires v4 of `algolia/algoliasearch-client-php`.

---

### Wildcard Tags

Tags no longer treat wildcard values as literal strings.

**Old:**
```antlers
{{ session:foo }}
{{ cookie:bar }}
{{ nav:main }}
{{ redirect:home }}
```

**New:**
```antlers
{{ session :handle="foo" }}
{{ cookie :handle="bar" }}
{{ nav :handle="main" }}
{{ redirect :url="home" }}
```

---

### Removed Methods

| Old | New |
|-----|-----|
| `Site::setConfig()` | `Site::setSites([...])` |
| `NavItem::active()` | Removed (no replacement) |
| `Entry::addLocalization()` | `Entry::makeLocalization('site')` |
| `ApiController::filterSortAndPaginate()` | `updateAndPaginate()` |

---

### Cache Driver

The `statamic` cache driver was removed.

```php
// config/cache.php
// Old
'driver' => 'statamic',

// New
'driver' => 'file',
```

---

### Template Tags

#### Relate Tag Removed

```antlers
{{# Old #}}
{{ relate:products }}
  {{ title }}
{{ /relate:products }}

{{# New #}}
{{ products }}
  {{ title }}
{{ /products }}
```

#### Docs Callout Partial

```blade
{{-- Old --}}
@include('statamic::partials.docs-callout')

{{-- New --}}
<ui-docs-callout :topic="__('Blueprints')" url="blueprints" />
```

---

### Section Fieldtype Deprecation

The Section fieldtype is deprecated. Use blueprint sections instead.

---

### URL Encoding Modifiers

`urlencode` and `rawurlencode` now encode forward slashes.

```antlers
{{# If you need to preserve slashes #}}
{{ my_string | urlencode_except_slashes }}
```

---

### Authentication Guard

The `logged_in` variable now uses the guard from Statamic's `users` config instead of Laravel's default guard.

---

### Static Caching Updates

| Old | New |
|-----|-----|
| `nocache_js_position` config | Removed |
| Combined nocache script | `StaticCache::nocacheJs()` |
| CSRF in nocache script | `StaticCache::csrfTokenJs()` |
| `statamic:nocache.replaced` event | Split into two events |

**New Events:**
- `statamic:nocache.replaced`
- `statamic:csrf.replaced`

---

### Link Fieldtype Responses

API and GraphQL now return link fieldtype data as objects:

**Old:**
```json
"link_field": "/the-url"
```

**New:**
```json
"link_field": {
  "url": "/the-url",
  "title": "The Title"
}
```

---

### Search Customization

Custom searchables must return reference collections:

```php
// Old
return Thing::query()->lazy();

// New
return Thing::query()->lazy()->pluck('reference');
```

Custom search drivers changes:
- `insertDocuments()` is now public
- Optional `fields()` method available

---

### Bard Strike Tags

Strike formatting output changed:

| Old | New |
|-----|-----|
| `<s>text</s>` | `<strike>text</strike>` |

Update CSS if needed:
```css
strike {
  text-decoration: line-through;
}
```

---

### Super User Permissions

Super users no longer bypass ALL permissions globally. Only Statamic-related functionality is auto-approved.

**Restore old behavior:**
```php
// AppServiceProvider.php
Gate::before(function ($user, $ability): ?bool {
    return optional(User::fromUser($user))->isSuper() ? true : null;
});
```

---

### Entry Status Queries

**Old (no longer works):**
```php
Entry::query()->where('status', 'published')->get();
```

**New:**
```php
Entry::query()->whereStatus('published')->get();
```

---

## Zero Impact Changes

### Nocache Database URLs

Nocache region URLs are now MD5-hashed in the database to avoid length limits. Existing regions regenerate automatically on first request.
