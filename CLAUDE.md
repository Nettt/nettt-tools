# Nettt Tools - AI Agent Instructions

## Project Overview

Laravel package providing deployment scripts and AI skills for Laravel and Statamic projects. Published on Packagist as `nettt/nettt-tools`.

## Architecture

```
src/
  Commands/          # Artisan commands (NetttInstallCommand, NetttStartCommand, NetttUpdateCommand)
  Enums/             # Environment, ProjectTyperoll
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

## External APIs

- **Envoyer API docs:** <https://envoyer.io/api-documentation> — consult this when adding/changing endpoints in `src/Services/EnvoyerService.php`. Key endpoints already used: project CRUD, server CRUD, environment GET/PUT (note: `GET /projects/{id}/environment` takes a JSON body `{"key":"..."}`), deployment hooks, deployments. Always verify the endpoint and payload shape against this URL before assuming.

## Commands

- `nettt:install` - First-time setup. Always runs `boost:install` as the final step.
- `nettt:start` - Interactive menu for local dev and production tasks. The local menu also exposes vm06 site management (new site / change domain).
- `nettt:update` - Post-update hook (triggered by `composer update`). Runs `boost:update` unless already in `post-update-cmd`.
- `nettt:vm06-new-site {domain} {slug}` - Create a new site on vm06 with Envoyer. Also reachable via the `nettt:start` menu. Resumable: progress is persisted to `.nettt-vm06-state.json` in the project root and the file is deleted on full success. Re-run the same command to resume after a crash. `--force-reset` discards stored state.
- `nettt:vm06-change-domain {old_domain} {new_domain}` - Change the domain of an existing vm06 project. Also reachable via the `nettt:start` menu. Resumable via `.nettt-vm06-domain-change-state.json` (same `--force-reset` flag).
- `nettt:vm06-publish-scripts` - Upload the four bundled vm06 site-management scripts (`addsite.sh`, `change-domain.sh`, `removesite.sh`, `create-db.sh`) from `resources/vm06/` to `/home/nettt/` on vm06. SCPs over SSH as user `nettt`, then `sudo chown nettt:nettt` + `chmod 755` per file so the artisan commands (`nettt:vm06-new-site`, `nettt:vm06-change-domain`) execute the latest version. Supports `--dry-run` to preview without uploading.

## Git Workflow

- **Branches:** `main` (production) and `develop` (development)
- **Releases:** Git-flow style with `release/*` branches, `--no-ff` merges, and annotated tags
- **Tags:** No `v` prefix (e.g., `1.16.0`, not `v1.16.0`)
- **Commits:** **Always English, never Dutch.** This applies to commit messages, branch names, PR titles and PR descriptions. Dutch is reserved for changelog entries in `changelog.md` (including example entries in skill documentation that illustrate the changelog format).

## Testing

```bash
./vendor/bin/pest
```

Architecture tests enforce: strict types, final classes, correct inheritance, no debugging statements.

## Key Design Decisions

- `boost:install` always runs last during `nettt:install` to ensure all packages are properly configured
- `nettt:update` skips `boost:update` if it's already in the project's `post-update-cmd` (avoids double execution)
- Legacy file removal during install is comprehensive for Statamic projects; Laravel currently only removes `gitdeploy.sh` / `git-deploy.sh`
- `ComposerScripts` support class centralizes all `composer.json` script manipulation
- Deployment targets are self-hosted only (vm06) — Laravel Cloud support was removed
- Push and pull (assets + database) works for both Statamic and Laravel projects
- Database sync uses `mysqldump`/`mysql` via SSH (remote uses `sudo`, reads DB name from `.env`)

## Updating vm06 Site-Management Scripts

The four shell scripts in `resources/vm06/` (`addsite.sh`, `change-domain.sh`, `removesite.sh`, `create-db.sh`) are the canonical source. They are executed on `vm06.nettt.nl` under `/home/nettt/` by the artisan vm06 commands (via `sudo sh /home/nettt/<script>.sh`). The package ships them, but vm06 itself must be kept in sync manually after every release that touches these scripts.

### Workflow when editing a script

1. Edit the file in `resources/vm06/` — never in `/home/nettt/` directly on the server, otherwise the next publish run will overwrite the manual change without warning.
2. Test locally where possible (syntax: `bash -n resources/vm06/<script>.sh`).
3. Bump the package version via `/nettt-release bugfix` (or `minor` if behavior changes meaningfully). Mention the script(s) in the changelog so consumers know to re-publish.
4. From any project that has the new `nettt/nettt-tools` version installed, run:

   ```bash
   php artisan nettt:vm06-publish-scripts --dry-run   # verify what would change
   php artisan nettt:vm06-publish-scripts             # actually upload
   ```

   The command SCPs each file to `/home/nettt/`, then runs `sudo chown nettt:nettt` and `chmod 755`. SSH-as-user `nettt` requires your public key in `/home/nettt/.ssh/authorized_keys` on vm06 (port 22222) and NOPASSWD sudo for chown/chmod — both of which are already in place for any existing vm06 maintainer.

### Important notes

- `resources/vm06/` is the only source of truth. The scripts no longer live in `prompts/`.
- The publish command uses a hardcoded `vm06.nettt.nl` / port `22222` / user `nettt` — not `NETTT_REMOTE_*` — so it works regardless of the host project's remote config.
- Run the publish command after **every** package update that bumps any of the four scripts. If you forget, the artisan vm06 commands will keep executing the older version that's still on the server.

## Updating Bundled Skills from Upstream

Some skills in `resources/boost/skills/` are sourced from external repositories. To update them, fetch all files from the upstream repo and overwrite the local copies.

### Upstream sources

| Local skill directory | Upstream repository | Upstream path |
|---|---|---|
| `agent-browser` | `vercel-labs/agent-browser` | `resources/boost/skills/agent-browser` |
| `frontend-design` | `anthropics/skills` | `resources/boost/skills/frontend-design` |
| `spatie-laravel-php-standards` | `spatie/boost-spatie-guidelines` | `resources/boost/skills/spatie-laravel-php-standards` |

### Update procedure

```bash
# 1. List upstream files (recursively for subdirs)
gh api repos/<owner>/<repo>/contents/<path> --jq '.[].path'

# 2. Fetch each file via GitHub API
gh api repos/<owner>/<repo>/contents/<file-path> --jq '.content' | base64 -d > /tmp/upstream-file

# 3. Overwrite local files and add any new files
cp /tmp/upstream-file resources/boost/skills/<skill>/<file>

# 4. Check for removed files upstream and delete locally
# 5. Commit and release
```

### Important notes

- Keep the local skill `name` in SKILL.md frontmatter in sync with the directory name
- If upstream renames the skill, rename the local directory too and update all references (CLAUDE.md, other skills that depend on it)
- After updating, check `git diff` to review changes before committing
