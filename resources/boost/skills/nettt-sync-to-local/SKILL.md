---
name: nettt-sync-to-local
description: Brings a Nettt project's local environment fully up to date with production in one pass — commits any pending local work, updates and builds all Composer/npm dependencies, and pulls production data (database / flat-file content, optionally files) down to local. For vm06 sites it verifies the Envoyer key and REMOTE_SITE_FOLDER are present in the root .env first.
---

# Nettt Sync to Local

Goal: end up with a clean, up-to-date local copy of a Nettt project that mirrors production data — in a single command.

Run this from the project root of a **consumer** project (a Laravel or Statamic site that has `nettt/nettt-tools` installed). It is **online → offline only**: it never pushes anything to production.

## Step 0: Safety check — local environment only

1. Read `APP_ENV` from `.env` (or run `php artisan tinker --execute="echo app()->environment();"`).
2. If the environment is `production` / `prod`, **STOP immediately** and report it. Pulling production data down may only run locally — the same guard exists in the underlying tooling and will refuse otherwise.

## Step 1: Commit all pending local changes

1. Run `git status`.
2. If there are any uncommitted changes:
   - Invoke the `/nettt-commit` skill to commit (and push) them. Don't ask for permission, just use it.
   - Wait for it to complete.
3. This protects local work **before** we update dependencies and overwrite local data further down.

## Step 2: Update and build dependencies

Updates stay **within the existing version constraints** — never bump majors or edit `composer.json` / `package.json` constraints automatically.

### 2a. Composer (within constraints)

```bash
composer update --no-interaction --ansi
```

If this fails (e.g. a dependency conflict), stop and report — do not continue to the data sync.

### 2b. npm (within constraints), if applicable

Only if `package.json` exists in the project root. Detect the JS package manager by lockfile and run install + update:

- `package-lock.json` → `npm install` then `npm update`
- `yarn.lock` → `yarn install` then `yarn upgrade`
- `pnpm-lock.yaml` → `pnpm install` then `pnpm update`
- `bun.lockb` → `bun install` then `bun update`

If there is no `package.json`, skip this sub-step.

### 2c. Build the front-end assets, if a build script exists

If `package.json` defines a `build` script, run it with the detected package manager (`npm run build` / `yarn build` / `pnpm build` / `bun run build`). If there is no `build` script, skip. A failing build stops the workflow.

### 2d. Commit the dependency / build updates

1. Run `git status`. If the update/build changed tracked files (e.g. `composer.lock`, `package-lock.json`, built assets):
   - Invoke `/nettt-commit` to commit + push them. It skips the changelog for pure dependency/lockfile changes. Don't ask for permission.
2. If nothing changed, continue.

### 2e. Clear caches

```bash
php artisan optimize:clear
```

## Step 3: Determine project type and hosting

1. **Project type** (auto-detect):
   - **Statamic** if `statamic/cms` is in `composer.json` (or the `Statamic\Statamic` class exists).
   - otherwise **Laravel**.
2. **Is it a vm06 site?** Decide from the root `.env`:
   - **vm06 site** → `NETTT_REMOTE_HOST` is **not** set (it falls back to the default `vm06.nettt.nl`). These sites are identified by `REMOTE_SITE_FOLDER` plus the Envoyer key in the root.
   - **Non-vm06 site** → `NETTT_REMOTE_HOST` **is** set to a custom host/URL pointing at wherever that site is hosted.
   - In short: a present, custom `NETTT_REMOTE_HOST` means it is **not** a vm06 site. If it is genuinely unclear, ask the user.

## Step 4: Verify vm06 prerequisites (vm06 sites only)

Before syncing, make sure the project **root `.env`** contains both of these. If either is missing, ask the user for the value and add it to `.env` (and to `.env.example` without the secret value):

- `REMOTE_SITE_FOLDER=` — the site's folder/slug under `/srv/www/sites` on vm06 (this is what the sync uses to locate the remote `.env`, database name and shared paths).
- `ENVOYER_API_TOKEN=` — the Envoyer key in the root, as required for vm06 sites.

Then confirm the server is reachable, e.g.:

```bash
ssh -p ${NETTT_REMOTE_PORT:-22222} ${NETTT_REMOTE_USER:-nettt}@${NETTT_REMOTE_HOST:-vm06.nettt.nl} "echo ok"
```

If it is **not** a vm06 site, make sure `NETTT_REMOTE_HOST` (the custom host/URL) and the other `NETTT_REMOTE_*` variables (`NETTT_REMOTE_USER`, `NETTT_REMOTE_PORT`, `NETTT_REMOTE_BASE`) plus `REMOTE_SITE_FOLDER` are configured for wherever production lives. If they are missing, stop and report what is needed.

## Step 5: Pull production data down to local

The **content/data always comes down**, regardless of Laravel or Statamic:

- **Laravel** → the database.
- **Statamic** → the flat-file content (content, users, form/blueprint resources). Statamic sites are flat-file; the Statamic pull does not include a database step.

Then **ask the user** whether to also sync the **files**:

- **Laravel** → `storage/app/public`.
- **Statamic** → `public/assets` (media).

Run the pull through the **direct** `nettt:pull` command. It is non-interactive (no menu, no confirmation prompts), so it works from any shell — including this session — and only stops on errors:

```bash
php artisan nettt:pull {target}
```

Pick `{target}` from the choices gathered above:

| Project | Files? | Command |
|---|---|---|
| Laravel | yes | `php artisan nettt:pull all` (database + `storage/app/public`) |
| Laravel | no | `php artisan nettt:pull database` |
| Statamic | yes | `php artisan nettt:pull all` (flat-file content + `public/assets`) |
| Statamic | no | `php artisan nettt:pull content` |

`nettt:pull all` automatically pulls the right set for the detected project type (Laravel → database + files; Statamic → content + files). The command runs its own pre-flight checks, pulls the data, and afterwards invalidates the local cache (`cache:clear`, `view:clear`, and `statamic:stache:clear` for Statamic).

> The interactive `nettt:start` → "Pull content/database from production" menu still exists and does the same thing, but it needs a live TTY. Prefer `nettt:pull` here so the workflow runs end-to-end without manual prompts.

## Step 6: Finalize

1. Rebuild the optimized caches:
   ```bash
   php artisan optimize:clear && php artisan optimize
   ```
2. Report a short summary to the user:
   - What was committed (pending work + dependency updates).
   - Composer/npm updated and build result.
   - Which production data was pulled (content/database always; files yes/no).

## Important notes

- **Online → offline only.** This skill never pushes to production and must never run with `APP_ENV=production`.
- **Content always syncs; files are opt-in** via the explicit question.
- Dependency updates stay **within existing constraints** (`composer update` / `npm update`) — no automatic major bumps.
- For **vm06 sites** the root `.env` must contain `ENVOYER_API_TOKEN` (the Envoyer key) and `REMOTE_SITE_FOLDER` before syncing — verify/add them in Step 4.
- The remote database pull reads the database name from the remote `.env` and streams `sudo mysqldump | gzip -1` over SSH into a local temporary file (no dump on the server); the local import targets the database from your local `.env`. The local database must already exist. Large databases (several GB) are fine: there is no wall-clock timeout, only a 5-minute idle timeout. A dump that fails verification is not imported; report the error and re-run the pull, do not import a dump by hand.
- If any step fails, report the error and stop — do not silently continue to a later step.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
