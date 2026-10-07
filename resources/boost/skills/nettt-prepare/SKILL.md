---
name: nettt-prepare
description: Prepare a Nettt Laravel/Statamic project for development in one go — pull latest code & content from git, update Composer, run migrations when applicable, build the frontend, and pull the database, flat-file content and assets from the production server (vm05/vm06). Use when the user wants to "prepare the dev environment", "get ready to develop", "refresh from production", or runs /nettt-prepare.
---

# Nettt Prepare Dev Environment

This skill gets a local Nettt project fully ready for development by running these steps in order:

1. Pull the latest code & content from git.
2. Update Composer dependencies.
3. Run database migrations (only for database-backed projects — Laravel, Nova, Filament).
4. Update & build the frontend (npm).
5. Pull the database, flat-file content and assets from the production server (vm05/vm06) via the official `nettt-tools` sync.
6. Invalidate local caches.

The remote sync reuses the exact same code as `php artisan nettt:start` → **pull**, but drives it non-interactively so the whole prepare can run automatically.

## When to use this skill

- The user wants to "prepare the dev environment" / "klaarmaken om te ontwikkelen".
- The user wants to refresh local content, assets and/or database from production.
- The user runs `/nettt-prepare`.

## Safety gates (check first — STOP if any fails)

1. **Must be LOCAL.** Run `php artisan env`. If it reports `production`/`staging`, or `grep '^APP_ENV=' .env` is not `local`, STOP:
   ```
   ❌ BLOCKED: /nettt-prepare may only be run from a LOCAL environment.
   ```
   The sync itself also refuses to run in production, but stop early.

2. **Must be a nettt-tools project.** Confirm `php artisan nettt:start --help` succeeds (the `nettt/nettt-tools` package is installed). If not, tell the user this skill only applies to Nettt projects and stop.

3. **Warn about the destructive remote pull.** Step 5 overwrites local content, assets and (for DB-backed projects) the local database with production data. Before running step 5, confirm with the user. Steps 1–4 are safe and run automatically.

## Steps

### Step 1: Pull the latest from git

1. Run `git status --short` to check the working tree.
2. If there are **uncommitted changes**:
   - Inform the user. Do **not** silently discard them.
   - Ask whether to (a) stash them (`git stash push -u -m nettt-prepare`), (b) commit first via the `/nettt-commit` skill, or (c) abort.
   - Keep in mind step 5 will overwrite local content/assets anyway, so committing local content that is about to be replaced is usually pointless — stashing or aborting is often the better choice.
3. Pull the latest for the current branch:
   ```bash
   git pull --ff-only
   ```
   If the fast-forward fails (diverged branches), report it and let the user resolve it before continuing.

### Step 2: Update Composer dependencies

```bash
composer update
```
If it fails, report the exit code and stop — the environment is not ready.

### Step 3: Run migrations (only when applicable)

1. Determine whether the project is database-backed. Read `composer.json` and check `require`/`require-dev` for any of:
   - `laravel/nova`
   - `filament/filament`
   - a plain Laravel project **without** `statamic/cms` (i.e. not a flat-file Statamic site)
2. **If database-backed:** run
   ```bash
   php artisan migrate --force
   ```
3. **If it is a flat-file Statamic project without Nova/Filament:** skip this step and say so — content lives in flat files, there is nothing to migrate.

### Step 4: Update & build the frontend

1. Only if `package.json` exists in the project root.
2. Run:
   ```bash
   npm install
   npm run build
   ```
3. If either fails, report the error. This is not fatal for the backend, but tell the user the frontend build did not complete.

### Step 5: Pull database, flat-file content and assets from production (vm05/vm06)

This uses the official non-interactive `nettt:pull` command (same sync code path as `nettt:start` → pull, but no menu). The remote target (vm05 or vm06) is whatever the project is configured for via `REMOTE_SITE_FOLDER` — this skill does not choose the server.

1. **Confirm** with the user (see safety gate 3) — this overwrites local data with production.
2. Run the pull. `all` automatically pulls the correct set for the detected project type (Statamic → flat-file content + `public/assets`; Laravel → database + `storage/app/public`):
   ```bash
   php artisan nettt:pull all
   ```
   To pull a subset, use `php artisan nettt:pull content` (flat files only), `database`, or `files`.
   The command runs its own pre-flight checks, pulls the data, and afterwards invalidates the local cache (`cache:clear`, `view:clear`, and `statamic:stache:clear` for Statamic) — so **Step 6 is already handled** when you use `nettt:pull`.
3. If the command exits non-zero, report which stage failed and stop. `CONNECTION`/rsync failures usually mean `REMOTE_SITE_FOLDER` or SSH config is wrong.
4. **Fallback** if `nettt:pull` is unavailable (older `nettt-tools`): fall back to the interactive command — tell the user to run it themselves in this session:
   ```
   ! php artisan nettt:start
   ```
   then choose **"Pull content/database from production"** and answer the prompts.

### Step 6: Invalidate local caches (only if you did NOT use `nettt:pull`)

`nettt:pull` already clears the caches after syncing, so **skip this step on the normal path.** Only run it if step 5 was done via the interactive `nettt:start` fallback, or if step 5 was skipped entirely:
```bash
php artisan cache:clear
php artisan view:clear
php artisan statamic:stache:clear   # Statamic projects only
```

### Step 7: Report

Summarise for the user:
- git: pulled / up to date (and whether anything was stashed).
- composer: updated.
- migrations: run / skipped (and why).
- frontend: built / skipped.
- remote sync: which of database / content / assets were pulled, from which remote.
- caches: cleared.

Finish with a clear "✅ Development environment is ready."

## Important notes

- **Local only.** Never run this against a production/staging checkout.
- **Destructive pull.** Step 5 overwrites local content, assets and the local database with production data. Always confirm before running it, and be mindful of uncommitted local content in step 1.
- **Server is config-driven.** vm05 vs vm06 is decided by the project's `REMOTE_SITE_FOLDER`, not by this skill.
- **Reuses official tooling.** The sync calls the same `nettt-tools` `SyncStrategy` as `nettt:start` → pull, so behaviour stays consistent with the rest of the toolset.
- **Stop on failure.** If any step fails, report the error and stop — a half-prepared environment is worse than a clear failure.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
