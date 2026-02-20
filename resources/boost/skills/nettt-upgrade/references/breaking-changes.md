# Breaking Changes Reference

This document contains known breaking changes for common Laravel ecosystem upgrades.

---

## Laravel 12 Breaking Changes

### HasUuids Trait

UUID generation changed to v7 (time-ordered):

```php
// For old behavior (v4 UUIDs):
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;

class Model extends Eloquent
{
    use HasVersion4Uuids;
}
```

### Image Validation

SVG is now excluded by default from `image` validation rule:

```php
// To allow SVG:
'file' => 'image:allow_svg'
```

### Filesystem Default Path

Default storage path has changed:

- **Old:** `storage/app`
- **New:** `storage/app/private`

### Removed Methods

- `Illuminate\Http\Request::root()` - use `url()` facade
- `Str::slug()` with custom separator as 2nd argument - use named parameter

### Database

- SQLite minimum version: 3.35.0
- MySQL minimum version: 8.0
- PostgreSQL minimum version: 12.0

---

## Nova 5 Breaking Changes

### Static Properties to Methods

```php
// OLD
public static $clickAction = 'edit';
public static $tableStyle = 'tight';
public static $showColumnBorders = true;

// NEW
public static function clickAction(): string
{
    return 'edit';
}

public static function tableStyle(): string
{
    return 'tight';
}

public static function showColumnBorders(): bool
{
    return true;
}
```

### Resource Index Methods

```php
// OLD
public static function indexQuery(NovaRequest $request, $query)

// NEW
public static function indexQuery(NovaRequest $request, Builder $query): Builder
```

### Tabs Package Removed

`eminiarts/nova-tabs` is no longer needed - use native Panels:

```php
// OLD
Tabs::make('Details', [
    Tab::make('Info', [...]),
])->withToolbar(),

// NEW
Panel::make('Info', [...])->collapsable(),
```

### Card Methods

```php
// OLD
public function uriKey()

// NEW
public static function uriKey(): string
```

### Filter Default Values

```php
// OLD
public function default()
{
    return 'active';
}

// NEW
public function default(): mixed
{
    return 'active';
}
```

---

## Livewire 4 Breaking Changes

### Listeners to Attributes

```php
// OLD
protected $listeners = [
    'eventName' => 'handleEvent',
    'refresh' => '$refresh',
];

// NEW
use Livewire\Attributes\On;

#[On('eventName')]
public function handleEvent() {}

#[On('refresh')]
public function refreshComponent() {}
```

### JavaScript Events

```javascript
// OLD
document.addEventListener('livewire:initialized', () => {})
Livewire.on('event', () => {})

// NEW
document.addEventListener('livewire:init', () => {})
Livewire.on('event', () => {})
```

### Wire:model

```html
<!-- OLD -->
<input wire:model.defer="name">

<!-- NEW (defer is now default) -->
<input wire:model="name">

<!-- For live updates -->
<input wire:model.live="name">
```

### Computed Properties

```php
// OLD
public function getFullNameProperty()
{
    return $this->first . ' ' . $this->last;
}

// NEW
use Livewire\Attributes\Computed;

#[Computed]
public function fullName()
{
    return $this->first . ' ' . $this->last;
}
```

### Form Objects

```php
// OLD
public $form = [
    'name' => '',
    'email' => '',
];

// NEW
use App\Livewire\Forms\ContactForm;

public ContactForm $form;
```

---

## Filament 5 Breaking Changes

### Panel Configuration

```php
// OLD
return $panel
    ->default()
    ->id('admin')
    ->path('admin');

// NEW - check latest Filament docs for exact changes
```

### Resource Configuration

Various method signatures have changed. Consult the official upgrade guide.

### Form Components

```php
// Various component namespaces have changed
// Check imports in all Resource files
```

---

## Spatie Packages Breaking Changes

### laravel-medialibrary v11

```php
// Conversions registration changed
public function registerMediaConversions(Media $media = null): void
{
    $this->addMediaConversion('thumb')
        ->width(100)
        ->height(100);
}
```

### laravel-permission v6

```php
// Cache configuration changed
// Check config/permission.php
```

---

## Troubleshooting

### Class Not Found Errors

1. Clear all caches:
```bash
php artisan config:clear
php artisan cache:clear
php artisan view:clear
composer dump-autoload
```

2. Check `bootstrap/providers.php` for missing providers

### Method Not Found Errors

1. Check if static properties have been converted to methods
2. Verify method signatures (return types added)

### Migration Errors

1. Check database compatibility requirements
2. Verify all migrations are up-to-date

### Asset/Styling Issues

1. Rebuild assets: `npm run build`
2. Clear browser cache
3. Check Vite configuration

### Queue/Job Failures

1. Restart queue workers
2. Check job class signatures for changes
