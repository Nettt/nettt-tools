# Nettt Tools - AI Agent Instructions

## Project Overview

Laravel package providing deployment scripts and AI skills for Laravel and Statamic projects. Published on Packagist as `nettt/nettt-tools`.

## Architecture

```
src/
  Commands/          # Artisan commands (NetttInstallCommand, NetttStartCommand, NetttUpdateCommand)
  Enums/             # Environment, ProjectType
  Services/          # ProjectDetector, DeploymentService, SyncService, SkillsPublisher
  Strategies/
    Install/         # InstallStrategy interface + Statamic/Laravel implementations
    Sync/            # SyncStrategy interface + SelfHostedSyncStrategy
  Support/           # RemoteConnection, SharedPaths, ComposerScripts
  NetttToolsServiceProvider.php
tests/
  Feature/           # Command tests
  Unit/              # Architecture, enum, service, and support tests
```

## Conventions

- All classes use `declare(strict_types=1)`
- All concrete classes are `final`
- Strategy pattern for install and sync operations
- Uses Laravel Prompts for CLI interactions (`info`, `warning`, `confirm`, `spin`, `select`)
- Uses `Process` facade for shell commands (never `exec()` or `shell_exec()`)
- No docblock annotations on methods with clear type hints
- Tests use Pest PHP

## Commands

- `nettt:install` - First-time setup. Always runs `boost:install` as the final step.
- `nettt:start` - Interactive menu for local dev and production tasks.
- `nettt:update` - Post-update hook (triggered by `composer update`). Runs `boost:update` unless already in `post-update-cmd`.

## Git Workflow

- **Branches:** `main` (production) and `develop` (development)
- **Releases:** Git-flow style with `release/*` branches, `--no-ff` merges, and annotated tags
- **Tags:** No `v` prefix (e.g., `1.16.0`, not `v1.16.0`)
- **Commits:** English commit messages, Dutch changelog entries

## Testing

```bash
./vendor/bin/pest
```

Architecture tests enforce: strict types, final classes, correct inheritance, no debugging statements.

## Key Design Decisions

- `boost:install` always runs last during `nettt:install` to ensure all packages are properly configured
- `nettt:update` skips `boost:update` if it's already in the project's `post-update-cmd` (avoids double execution)
- Legacy file removal during install only works for Statamic projects (Laravel is TODO)
- `ComposerScripts` support class centralizes all `composer.json` script manipulation
- Deployment targets are self-hosted only (vm06) — Laravel Cloud support was removed
- Push and pull (assets + database) works for both Statamic and Laravel projects
- Database sync uses `mysqldump`/`mysql` via SSH (remote uses `sudo`, reads DB name from `.env`)
