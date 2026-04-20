# Breaking Changes Reference - Laravel 13

This document contains known breaking changes when upgrading from Laravel 12 to Laravel 13.

---

## High Impact

### CSRF Middleware Rename

`VerifyCsrfToken` / `ValidateCsrfToken` renamed to `PreventRequestForgery`:

```php
// OLD
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

// NEW
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
```

**Affects:** bootstrap/app.php, route definitions, tests, any middleware references.

**In bootstrap/app.php:**

```php
// OLD
->validateCsrfTokens(except: ['stripe/*'])

// NEW
->preventRequestForgery(except: ['stripe/*'])
```

---

## Medium Impact

### Cache Serialization Security

New `serializable_classes` config in `config/cache.php`:

```php
// Disallow all object unserialization (safest)
'serializable_classes' => false,

// Or allow specific classes
'serializable_classes' => [
    App\Data\CachedStats::class,
],
```

### Cache Prefix & Session Cookie Format Change

Default formats changed:

```
// Laravel 12
myapp_cache_     (underscores)
myapp_session    (underscores)

// Laravel 13
myapp-cache-     (hyphens)
myapp_session    (snake_case, unchanged for session)
```

**Fix:** Explicitly set `CACHE_PREFIX`, `REDIS_PREFIX`, and `SESSION_COOKIE` in `.env` to keep existing values.

---

## Low Impact

### Container Nullable Injection

`Container::call()` now respects nullable defaults instead of auto-resolving:

```php
// OLD: $date was always resolved to Carbon instance
$container->call(function (?Carbon $date = null) {
    return $date; // Carbon instance
});

// NEW: $date is null if not explicitly bound
$container->call(function (?Carbon $date = null) {
    return $date; // null
});
```

### Model Boot Restriction

Cannot instantiate models during `boot()`:

```php
// OLD - Throws LogicException in Laravel 13
protected static function boot()
{
    parent::boot();
    (new static())->getTable();
}
```

### Polymorphic Pivot Table Names

Inferred pivot table names are now pluralized. Explicitly define if relying on old names:

```php
class MyPivot extends Pivot
{
    protected $table = 'your_table_name';
}
```

### MySQL DELETE with JOIN

`DELETE ... JOIN` queries now include `ORDER BY` and `LIMIT`. May cause `QueryException` on some MySQL/MariaDB versions.

### JobAttempted Event

```php
// OLD
$event->exceptionOccurred; // Boolean

// NEW
$event->exception; // Throwable|null
```

### QueueBusy Event

```php
// OLD
$event->connection;

// NEW
$event->connectionName;
```

### Domain Route Precedence

Routes with explicit domains now prioritized over non-domain routes.

### Password Reset Subject

```
// OLD: "Reset Password Notification"
// NEW: "Reset your password"
```

### Pagination View Names

```php
// OLD
pagination::default
pagination::simple-default

// NEW
pagination::bootstrap-3
pagination::simple-bootstrap-3
```

### Js::from Unicode

Now uses `JSON_UNESCAPED_UNICODE` by default. Accented characters no longer escaped.

### Manager::extend Callback Binding

`$this` in `Manager::extend()` callbacks now refers to the manager instance, not the service provider.

### String Factory Reset in Tests

`Str::createUuidsUsing()` / `Str::createUlidsUsing()` reset between test methods.

### Schedule Deferral

`withScheduling()` callbacks now deferred until Schedule service is resolved.

---

## New Contract Methods

If implementing these contracts, add the required methods:

### Cache Store Contract

```php
public function touch($key, $seconds);
```

### Queue Contract

```php
public function pendingSize($queue = null);
public function delayedSize($queue = null);
public function reservedSize($queue = null);
public function creationTimeOfOldestPendingJob($queue = null);
```

### Dispatcher Contract

```php
public function dispatchAfterResponse($command, $handler = null);
```

### ResponseFactory Contract

```php
public function eventStream(...);
```

### MustVerifyEmail Contract

```php
public function markEmailAsUnverified();
```

---

## Troubleshooting

### CSRF / 419 Errors After Upgrade

1. Check all `VerifyCsrfToken` references are updated to `PreventRequestForgery`
2. Check `bootstrap/app.php` for `validateCsrfTokens` → `preventRequestForgery`
3. Clear config cache: `php artisan config:clear`

### Session / Login Issues

1. Check if `SESSION_COOKIE` is explicitly set in `.env`
2. Old sessions will be invalidated if the cookie name changed
3. Clear sessions: `php artisan session:table && php artisan migrate`

### Cache Miss After Upgrade

1. Check if `CACHE_PREFIX` is explicitly set in `.env`
2. Old cache entries use old prefix and won't be found
3. Flush cache: `php artisan cache:clear`

### Serialization Errors

1. Add classes to `serializable_classes` in `config/cache.php`
2. Or refactor to store arrays/JSON instead of objects

### Model Boot Errors

1. Look for `new static()` or `new self()` inside `boot()` methods
2. Move logic to model events or outside the boot cycle

### Queue Job Failures

1. Check event listeners for `exceptionOccurred` → `exception`
2. Check listeners for `QueueBusy` `connection` → `connectionName`
3. Restart queue workers after upgrade
