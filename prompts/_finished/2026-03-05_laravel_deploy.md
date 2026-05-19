# Plan: Laravel Push Support in nettt-tools

## Context

nettt-tools ondersteunt momenteel alleen push (assets + content) voor Statamic projecten. Voor Laravel projecten is pull al deels werkend (storage sync), maar push is expliciet geblokkeerd en database pull/push gebruikt niet-bestaande artisan commands (`db:dump`/`db:import`).

Voor het lanceren van Laravel projecten is het essentieel om lokale data (storage/app/public + MySQL database) naar productie te kunnen pushen. Dit moet generiek werken voor elk Laravel + MySQL project.

### MySQL setup
- **Remote (vm06):** `sudo mysqldump` / `sudo mysql` werkt zonder credentials. DB naam uit `.env` via `source .env && echo $DB_DATABASE`
- **Lokaal (Herd):** `mysqldump` / `mysql` werkt zonder credentials. DB naam uit Laravel config: `config('database.connections.mysql.database')`

---

## Changes

### 1. SyncStrategy interface — add pushDatabase + supportsDatabasePush

**File:** `src/Strategies/Sync/SyncStrategy.php`

Add:
```php
public function pushDatabase(): int;
public function supportsDatabasePush(): bool;
```

### 2. SelfHostedSyncStrategy — full Laravel support

**File:** `src/Strategies/Sync/SelfHostedSyncStrategy.php`

**a) `pushAssets()` — remove Statamic-only guard, add Laravel dispatch:**
```php
public function pushAssets(ProjectType $type): int
{
    return $type->isStatamic()
        ? $this->pushStatamic()
        : $this->pushLaravel();
}
```

**b) Add `pushLaravel()` — reuses existing `pushSharedPath()`:**
```php
private function pushLaravel(): int
{
    $paths = SharedPaths::laravel();
    info('Pushing Laravel assets to production...');
    foreach ($paths as $path) {
        $this->pushSharedPath($path);
    }
    info('Laravel assets pushed successfully.');
    return 0;
}
```

**c) Refactor `pullDatabase()` — replace broken artisan commands with mysqldump/mysql:**
```
Remote: ssh → cd {path}/current && source .env && sudo mysqldump $DB_DATABASE --single-transaction --quick > /tmp/{site}_dump_{timestamp}.sql
Download: rsync from remote /tmp/dump.sql to local /tmp/dump.sql
Local: mysql {config('database.connections.mysql.database')} < /tmp/dump.sql
Cleanup: delete local + remote dump files
```

**d) Add `pushDatabase()` — inverse of pullDatabase:**
```
Local: mysqldump {config('database.connections.mysql.database')} --single-transaction --quick > /tmp/{site}_push_{timestamp}.sql
Upload: scp local /tmp/dump.sql to remote /tmp/dump.sql
Remote: ssh → cd {path}/current && source .env && sudo mysql $DB_DATABASE < /tmp/dump.sql
Cleanup: delete local + remote dump files
```

**e) Add `supportsDatabasePush()` — returns `true`**

**f) Update `createRemoteBackup()` — include all paths:**
Replace `SharedPaths::statamic()` with `array_merge(SharedPaths::statamic(), SharedPaths::laravel())` — tar with `2>/dev/null || true` handles non-existent paths.

### 3. RemoteConnection — add scpToRemote()

**File:** `src/Support/RemoteConnection.php`

```php
public function scpToRemote(string $localPath, string $remotePath): ProcessResult
{
    return Process::timeout(600)->run(sprintf(
        'scp -P %d %s %s@%s:%s',
        $this->port,
        escapeshellarg($localPath),
        $this->user,
        $this->host,
        escapeshellarg($remotePath)
    ));
}
```

### 4. LaravelCloudSyncStrategy — add pushDatabase + supportsDatabasePush

**File:** `src/Strategies/Sync/LaravelCloudSyncStrategy.php`

- Add `supportsDatabasePush(): bool` — returns `$this->database->isConfigured()`
- Add `pushDatabase(): int` — dumps local DB, imports via `CloudDatabaseConnection::importFromFile()`

### 5. CloudDatabaseConnection — add importFromFile()

**File:** `src/Support/CloudDatabaseConnection.php`

Symmetric to existing `dumpToFile()`:
```php
public function importFromFile(string $inputPath): bool
{
    // mysql {connectionFlags} {database} < {inputPath}
}
```
Reuses existing `buildConnectionFlags()` and `parseUrl()`.

### 6. SyncService — remove Statamic-only restriction, add DB push flow

**File:** `src/Services/SyncService.php`

**`push()` method:**
- Remove `if (! $type->isStatamic())` guard (line 78-82)
- After successful `pushAssets()`, offer database push for non-Statamic:
  - Extra confirmation: "FINAL WARNING: This will REPLACE the production database"
  - Call `$this->strategy->pushDatabase()`

**`createBackup()` method:**
- No changes needed — already uses `SharedPaths::laravel()` for non-Statamic

### 7. NetttStartCommand — show push for all project types

**File:** `src/Commands/NetttStartCommand.php`

- Remove `if ($type->isStatamic())` guard on push option (line 103-105)
- Always show push option in local menu
- Update push label to indicate "launch" purpose

### 8. DeploymentService — add shared path linking for Laravel

**File:** `src/Services/DeploymentService.php`

In `deployLaravel()`, add shared path linking before migrations:
```php
$laravelPaths = SharedPaths::laravel();
$this->ensureDirectory($this->sharedDir);
foreach ($laravelPaths as $path) {
    $this->linkToShared($path);
}
$this->fixPermissions();
```
Existing `linkToShared()` method handles all edge cases (first deploy, existing shared dir, etc.).

### 9. Tests

**`tests/Unit/Services/SyncServiceTest.php`** — add:
- `pushDatabase` exists on SyncStrategy interface
- `supportsDatabasePush` exists on SyncStrategy interface

**`tests/Unit/Services/RemoteConnectionTest.php`** — add:
- `scpToRemote` method exists

---

## Files Summary

| File | Change |
|------|--------|
| `src/Strategies/Sync/SyncStrategy.php` | +2 interface methods |
| `src/Strategies/Sync/SelfHostedSyncStrategy.php` | Remove guard, +pushLaravel(), +pushDatabase(), refactor pullDatabase() |
| `src/Strategies/Sync/LaravelCloudSyncStrategy.php` | +pushDatabase(), +supportsDatabasePush() |
| `src/Support/RemoteConnection.php` | +scpToRemote() |
| `src/Support/CloudDatabaseConnection.php` | +importFromFile() |
| `src/Services/SyncService.php` | Remove Statamic guard, add DB push flow |
| `src/Commands/NetttStartCommand.php` | Show push for all types, update labels |
| `src/Services/DeploymentService.php` | Add shared path linking for Laravel |
| `tests/Unit/Services/SyncServiceTest.php` | +3 tests |
| `tests/Unit/Services/RemoteConnectionTest.php` | +1 test |

## Implementation Order

1. `SyncStrategy.php` — interface first
2. `RemoteConnection.php` — add scpToRemote()
3. `CloudDatabaseConnection.php` — add importFromFile()
4. `SelfHostedSyncStrategy.php` — all changes (biggest file)
5. `LaravelCloudSyncStrategy.php` — add push methods
6. `SyncService.php` — remove guards, add DB push flow
7. `NetttStartCommand.php` — show push for all types
8. `DeploymentService.php` — shared path linking
9. Tests

## Verification

1. `cd vendor/nettt/nettt-tools && ./vendor/bin/pest` — all tests pass
2. `php artisan nettt:start` — verify push option appears for Laravel
3. Test push/pull database via VM06 SSH connection
4. Architecture tests verify strict types, final classes, interface compliance
