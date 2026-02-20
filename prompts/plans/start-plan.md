# Nettt Tools Package - Implementation Plan

## Overview

Create `nettt/nettt-tools`, a Laravel 12+ package providing deployment scripts and AI skills for Laravel and Statamic projects.

**Dependencies:** Laravel 12+, Laravel Boost 2+, Laravel Prompts

**Documentation:** https://laravel.com/docs/12.x/prompts

---

## Single Command: `nettt:start`

```bash
# Interactive mode (shows menu based on environment)
php artisan nettt:start

# Production shortcuts (skip menu)
php artisan nettt:start --deploy
php artisan nettt:start --optimize
```

### Command Signature

```php
protected $signature = 'nettt:start
    {--deploy : Run deployment tasks (production only)}
    {--optimize : Run optimization tasks (production only)}';
```

### Menu Flow

**Local Environment:**
```
What would you like to do?
> Pull content/database from production
  Create a new release
  Publish AI skills
```

**Production Environment:**
```
What would you like to do?
> Run deployment tasks
  Run optimization tasks
```

---

## Package Structure

```
nettt-tools/
├── config/nettt-tools.php
├── resources/boost/skills/          # All 20 skills
├── src/
│   ├── Commands/
│   │   └── NetttStartCommand.php    # Single command with all logic
│   ├── Enums/
│   │   ├── Environment.php          # Local, Production
│   │   ├── ProjectType.php          # Laravel, Statamic
│   │   └── VersionBump.php          # Major, Minor, Patch
│   ├── Services/
│   │   ├── ProjectDetector.php
│   │   ├── DeploymentService.php    # Handles deploy for both types
│   │   ├── SyncService.php          # Handles pull for both types
│   │   ├── ReleaseService.php       # Git versioning
│   │   └── SkillsPublisher.php      # Publishes skills to project
│   ├── Support/
│   │   └── RemoteConnection.php     # SSH/rsync wrapper
│   └── NetttToolsServiceProvider.php
├── tests/
├── composer.json
├── pint.json
└── README.md
```

---

## Implementation Steps

### Phase 1: Package Foundation
- [ ] Create `composer.json` with dependencies
- [ ] Create `NetttToolsServiceProvider`
- [ ] Create `config/nettt-tools.php`
- [ ] Create Enums: `Environment`, `ProjectType`, `VersionBump`
- [ ] Implement `ProjectDetector` service
- [ ] Commit: "Initial package structure"

### Phase 2: Support Classes
- [ ] Create `RemoteConnection` service for SSH/rsync
- [ ] Commit: "Add remote connection support"

### Phase 3: Services
- [ ] `SyncService` - Pull logic:
  - Laravel: Database dump + storage/app (rsync)
  - Statamic: Content, assets, forms, users (based on pullcontent.sh)
  - Backup before sync
- [ ] `ReleaseService` - Git versioning (based on release.sh):
  - Version bump selection
  - Merge develop → main
  - Tag and push
- [ ] `DeploymentService` - Deploy logic (based on deploy.sh):
  - Laravel: Migrations, clear cache
  - Statamic: Shared storage symlinks, permissions, npm build
- [ ] `SkillsPublisher` - Publish skills to `.ai/skills/`
- [ ] Commit: "Add core services"

### Phase 4: Main Command
- [ ] `NetttStartCommand`:
  - Detect environment + project type
  - Handle `--deploy` and `--optimize` flags (skip menu)
  - Show menu based on environment
  - Local options: Pull, Release, Publish Skills
  - Production options: Deploy, Optimize
- [ ] Commit: "Add nettt:start command"

### Phase 5: Skills Integration
- [ ] Copy all 20 skills from `~/.claude/skills/` to `resources/boost/skills/`
- [ ] Commit: "Add AI skills"

### Phase 6: Testing & Documentation
- [ ] Write Pest tests
- [ ] Run Laravel Pint
- [ ] Use Laravel simplifier agent
- [ ] Write README.md
- [ ] Commit: "Add tests and documentation"

---

## Key Configuration (config/nettt-tools.php)

```php
return [
    'remote' => [
        'host' => env('NETTT_REMOTE_HOST', 'vm06.nettt.nl'),
        'user' => env('NETTT_REMOTE_USER', 'nettt'),
        'port' => env('NETTT_REMOTE_PORT', 22222),
        'base_path' => env('NETTT_REMOTE_BASE', '/srv/www/sites'),
        'site_folder' => env('REMOTE_SITE_FOLDER'),
    ],
    'project_type' => env('NETTT_PROJECT_TYPE'), // Override auto-detection
    'shared' => [
        'statamic_paths' => ['content', 'public/assets', 'resources/blueprints/forms', 'resources/forms', 'users'],
        'storage_paths' => ['storage/form_data', 'storage/forms'],
        'laravel_paths' => ['storage/app/public'],
    ],
    'git' => [
        'main_branch' => env('NETTT_MAIN_BRANCH', 'main'),
        'develop_branch' => env('NETTT_DEVELOP_BRANCH', 'develop'),
    ],
    'static_cache' => [
        'enabled' => env('NETTT_STATIC_CACHE', false),
        'warm_on_deploy' => env('NETTT_WARM_CACHE', true),
    ],
];
```

---

## Command Implementation

```php
// src/Commands/NetttStartCommand.php
class NetttStartCommand extends Command
{
    protected $signature = 'nettt:start
        {--deploy : Run deployment tasks (production only)}
        {--optimize : Run optimization tasks (production only)}';

    public function handle(
        ProjectDetector $detector,
        DeploymentService $deployment,
        SyncService $sync,
        ReleaseService $release,
        SkillsPublisher $skills
    ): int {
        $env = $detector->detectEnvironment();
        $type = $detector->detectProjectType();

        info("Environment: {$env->value}");
        info("Project Type: {$type->value}");

        // Handle production flags (skip menu)
        if ($env === Environment::Production) {
            if ($this->option('deploy')) {
                return $deployment->run($type);
            }
            if ($this->option('optimize')) {
                return $deployment->optimize($type);
            }
        }

        // Show interactive menu
        return match ($env) {
            Environment::Local => $this->localMenu($sync, $release, $skills, $type),
            Environment::Production => $this->productionMenu($deployment, $type),
        };
    }

    private function localMenu(...): int
    {
        $action = select(
            label: 'What would you like to do?',
            options: [
                'pull' => 'Pull content/database from production',
                'release' => 'Create a new release',
                'skills' => 'Publish AI skills',
            ]
        );

        return match ($action) {
            'pull' => $sync->pull($type),
            'release' => $release->create(),
            'skills' => $skills->publish(),
        };
    }

    private function productionMenu(...): int
    {
        $action = select(
            label: 'What would you like to do?',
            options: [
                'deploy' => 'Run deployment tasks',
                'optimize' => 'Run optimization tasks',
            ]
        );

        return match ($action) {
            'deploy' => $deployment->run($type),
            'optimize' => $deployment->optimize($type),
        };
    }
}
```

---

## Reference Files

- `prompts/statamic-scripts/deploy.sh` → `DeploymentService` (Statamic logic)
- `prompts/statamic-scripts/pullcontent.sh` → `SyncService` (Statamic logic)
- `prompts/statamic-scripts/release.sh` → `ReleaseService`
- `~/.claude/skills/*` → `resources/boost/skills/`

---

## Laravel Prompts Usage

```php
use function Laravel\Prompts\select;
use function Laravel\Prompts\confirm;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\progress;
use function Laravel\Prompts\info;
use function Laravel\Prompts\warning;
use function Laravel\Prompts\error;

// Menu selection
$action = select(
    label: 'What would you like to do?',
    options: [
        'pull' => 'Pull content/database from production',
        'release' => 'Create a new release',
        'skills' => 'Publish AI skills',
    ]
);

// Confirmation before destructive operations
$confirmed = confirm(
    label: 'This will overwrite local data. Continue?',
    default: false,
    hint: 'A backup will be created first.'
);

// Version bump selection
$bump = select(
    label: 'What type of release?',
    options: [
        'patch' => 'Patch (bugfix) - v1.0.0 → v1.0.1',
        'minor' => 'Minor (feature) - v1.0.0 → v1.1.0',
        'major' => 'Major (breaking) - v1.0.0 → v2.0.0',
    ],
    default: 'patch'
);

// Long operations with spinner
spin(
    callback: fn () => $this->syncService->pull(),
    message: 'Syncing content from production...'
);

// Output messages
info('Environment: local');
warning('This will overwrite local content');
error('Failed to connect to remote server');
```

---

## Verification

### Manual Testing
```bash
# Local environment
php artisan nettt:start              # Shows: Pull, Release, Publish Skills
php artisan nettt:start              # Select "Pull" - test sync
php artisan nettt:start              # Select "Release" - test git versioning
php artisan nettt:start              # Select "Publish AI skills"

# Production environment
php artisan nettt:start              # Shows: Deploy, Optimize
php artisan nettt:start --deploy     # Skip menu, run deploy
php artisan nettt:start --optimize   # Skip menu, run optimize

# Skills verification
ls .ai/skills/                       # Should show all 20 skills
```

### Automated Tests
- ProjectDetector identifies environment and project type correctly
- Flags bypass menu in production
- Services execute correct logic per project type
