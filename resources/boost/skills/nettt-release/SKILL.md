---
name: nettt-release
description: Creates a new major, minor, or bugfix release using git-flow style branching. Enforces a mandatory pre-release quality gate (update dependencies, build, test) before anything is merged to main. Creates visible merge commits for proper branch visualization in tools like Sourcetree.
---

# Nettt Release Workflow (Git-Flow Style)

Execute the following steps when this skill is invoked. This workflow creates proper merge commits for visible branching in git visualization tools.

**Hard rule:** nothing reaches `main` unless the mandatory quality gate in **Step 4** passes completely. Dependencies must be up to date, the build must succeed, and the project's full gate (`composer ci:check` when it exists) must be green. If any part of the gate fails, the workflow stops before a release branch is even created.

## Step 1: Determine the release type

Ask the user which type of release they want to create:

1. **Major** (x.0.0) - Breaking changes or major new features
2. **Minor** (0.x.0) - New features, backwards compatible
3. **Bugfix/Patch** (0.0.x) - Bug fixes, backwards compatible

If the user provided the release type in their command (e.g., `/nettt-release minor`), use that.

## Step 2: Determine the version number first

1. Get the latest tag: `git describe --tags --abbrev=0 2>/dev/null`
2. Detect the version prefix convention:
   - If the latest tag starts with 'v' (e.g., `v1.2.3`), use the 'v' prefix
   - If the latest tag has no prefix (e.g., `1.2.3`), do NOT use the 'v' prefix
   - If there are no previous tags, default to using the 'v' prefix
3. Parse the current version (strip the 'v' prefix if present)
4. Increment based on release type:
   - **Major**: Increment first number, reset others to 0 (1.2.3 → 2.0.0)
   - **Minor**: Increment second number, reset patch to 0 (1.2.3 → 1.3.0)
   - **Bugfix/Patch**: Increment third number (1.2.3 → 1.2.4)
5. Display the new version to the user (with or without prefix as detected)

## Step 3: Ensure we're on develop and check for uncommitted changes

1. Check the current branch: `git branch --show-current`
2. If not on `develop`:
   - Checkout to develop: `git checkout develop`
3. Pull latest changes: `git pull origin develop`
4. Run `git status` to check for any uncommitted changes
5. If there are uncommitted files or changes:
   - Inform the user that there are pending changes
   - Invoke the `/nettt-commit` skill to commit all changes first — don't ask for permission, just use it
   - Wait for the commit to complete before continuing

## Step 4: Mandatory pre-release quality gate

This step is **mandatory and blocking**. Run it on `develop`, in the exact order below.

**Failure handling (forced):** if ANY command in this step exits non-zero, STOP the entire workflow immediately:

- Do **not** create a release branch.
- Do **not** merge to `main`, do **not** tag, do **not** push.
- Do **not** commit anything. Leave the changed dependency/lock files in the working tree exactly as they are so the user can inspect and fix them.
- Report precisely which sub-step failed, including the relevant command output.

Updates stay **within the existing version constraints** — never bump majors or edit `composer.json` / `package.json` constraints automatically.

### 4a. Update Composer dependencies (within constraints)

Every Nettt project uses Composer, so this always runs:

```bash
composer update --no-interaction --ansi
```

A non-zero exit (e.g. a dependency conflict) aborts the release.

### 4b. Update npm dependencies (within constraints), if applicable

Only run this if `package.json` exists in the project root. Detect the JS package manager by lockfile and use the matching commands:

- `package-lock.json` → `npm install` then `npm update`
- `yarn.lock` → `yarn install` then `yarn upgrade`
- `pnpm-lock.yaml` → `pnpm install` then `pnpm update`
- `bun.lockb` → `bun install` then `bun update`

If there is no `package.json`, skip this sub-step (this is **not** a failure).

### 4c. Build the front-end assets, if a build script exists

If `package.json` defines a `build` script, run it with the detected package manager:

- npm → `npm run build`
- yarn → `yarn build`
- pnpm → `pnpm build`
- bun → `bun run build`

If there is no `build` script, skip (not a failure). A non-zero exit here aborts the release.

### 4d. Clear Laravel caches (if `artisan` exists)

If `artisan` exists in the project root:

```bash
php artisan optimize:clear
```

This prevents stale cached config/routes from hiding problems during the test run. Skip silently if there is no `artisan` file.

### 4e. Run the project's full quality gate

Run the most complete gate the project defines, and only that one:

- `composer.json` defines a `ci:check` script → `composer ci:check`. This is the project's own
  definition of "ready to ship": frontend lint/format, PHP formatting and the whole test suite,
  browser tests included.
- else `composer.json` defines a `test` script → `composer test`
- else `vendor/bin/pest` exists → `./vendor/bin/pest`
- else `vendor/bin/phpunit` exists → `./vendor/bin/phpunit`
- else: **no test suite found**. Do not silently continue — a release must be tested. Stop, warn the user that no tests were found, and require an explicit confirmation before proceeding. Without that confirmation, abort the release.

Everything must be green. A failing test, a lint or formatting error, a **skipped** browser test
and an **incomplete** test all abort the release. Never pass `--exclude-group`, `--filter` or any
other flag that narrows the run, and never mark a test skipped to get past the gate.

Browser tests (Pest's browser plugin) need Playwright. When they fail with a message that the
browser is missing, run `npx playwright install chromium` once and rerun the gate; do not skip
them.

Security is part of this gate, not a second one: the project's own suite carries the tests that send hostile input ("Security for every new feature" in the project's AGENTS.md / CLAUDE.md). When the release contains a new or changed form, parameter, route, upload or permission and `git diff <latest tag>..develop -- tests` shows no test for it, stop and tell the user before releasing.

This local gate is the only full test run. The vm06 deploy hook runs just the `deploy` group
against production content and does not block a deploy, so nothing that is red here may reach
`main`.

### 4f. vm06 hostname check (non-blocking)

Only when `.env` has `REMOTE_SITE_FOLDER` (the project runs on vm06). This check warns but never aborts the release.

1. Read `REMOTE_SITE_FOLDER` and `APP_URL` from `.env.example` or `.env`.
2. Apply the vm06 hostname rule: an apex domain (e.g. `nettt.nl`) must run on `www.nettt.nl`; a subdomain (e.g. `store.craithlab.com`, `x.n3ttt.nl`) never gets `www.`
3. If `REMOTE_SITE_FOLDER` is an apex domain without `www.`, warn the user.
4. For a live domain, run `curl -s -o /dev/null -w '%{http_code} %{redirect_url}' http://<apex>/` and the same for `https://<apex>/`. Each must return a single `301` to `https://www.<apex>/`. If it doesn't, advise `/nettt-vm06-repair-hostnames` (don't run it as part of the release).

### 4g. Commit the dependency updates

Only reached if 4a–4e all passed.

1. Run `git status` to check whether the updates changed any files (e.g. `composer.lock`, `package-lock.json`, built assets).
2. If there are changes:
   - Invoke the `/nettt-commit` skill to add a changelog entry and commit + push the dependency updates to `develop`. Don't ask for permission, just use it.
   - Wait for it to complete before continuing.
3. If there are no changes (everything was already up to date), continue without committing.

Only once the gate is fully green and any updates are committed may the workflow proceed.

## Step 5: Create a release branch

1. Create and checkout the release branch from develop:
   ```bash
   git checkout -b release/<version> develop
   ```
   Example: `git checkout -b release/v1.12.0 develop`

2. This branch is where any last-minute release preparations can be made

## Step 6: Prune remote tracking branches

1. Clean up stale remote tracking branches: `git fetch --prune`
2. **Never** ask the user about keeping/deleting other local branches — leave them untouched.

## Step 7: Merge release branch into main (with merge commit)

1. Checkout main: `git checkout main`
2. Pull latest: `git pull origin main`
3. Merge the release branch with `--no-ff` to create a merge commit:
   ```bash
   git merge --no-ff release/<version> -m "Merge branch 'release/<version>'"
   ```
   Example: `git merge --no-ff release/v1.12.0 -m "Merge branch 'release/v1.12.0'"`

## Step 8: Create the release tag on main

1. Create an annotated tag on main:
   ```bash
   git tag -a <version> -m "Release <version>"
   ```
   Example with prefix: `git tag -a v1.12.0 -m "Release v1.12.0"`

## Step 9: Merge tag back into develop (with merge commit)

1. Checkout develop: `git checkout develop`
2. Merge the tag with `--no-ff` to create a merge commit:
   ```bash
   git merge --no-ff <tag> -m "Merge tag '<version>' into develop"
   ```
   Example: `git merge --no-ff v1.12.0 -m "Merge tag 'v1.12.0' into develop"`

## Step 10: Delete the release branch

1. Delete the local release branch:
   ```bash
   git branch -d release/<version>
   ```

## Step 11: Push everything to remote

1. Push main with the merge commit: `git push origin main`
2. Push the tag: `git push origin <tag>`
3. Push develop with the merge commit: `git push origin develop`

## Step 12: Confirm the release

Report to the user:
- The new version number
- A short summary of the quality gate result (dependencies updated, build OK, which gate ran - e.g. `composer ci:check` - and that it was fully green)
- Confirmation that the release was pushed successfully
- Note that proper merge commits were created for branch visualization

## Important notes

- The **Step 4 quality gate is non-negotiable**: dependencies updated within constraints, build green, the full gate (`composer ci:check` when defined) green with nothing skipped. If it fails, the release never reaches main and nothing is committed.
- Dependency updates stay **within existing constraints** — never auto-bump majors or rewrite `composer.json` / `package.json` constraints.
- Always use `--no-ff` for merges to create merge commits (this creates the visible branching)
- Always use semantic versioning (MAJOR.MINOR.PATCH)
- Detect the version prefix convention from existing tags
- If there are no previous tags, default to 'v' prefix and start from v1.0.0 for major, v0.1.0 for minor, or v0.0.1 for bugfix
- NEVER force push or rewrite history on main/master
- NEVER ask the user whether to keep or delete branches — always keep them
- If any step fails, report the error and stop the workflow

## Git graph visualization

After a release, your git graph should look like this:

```
*   (main) Merge branch 'release/v1.12.0'
|\
| * (release/v1.12.0) commit on release branch (if any)
|/
| *   (develop) Merge tag 'v1.12.0' into develop
| |\
| |/
|/|
* | (tag: v1.12.0) Release v1.12.0
|/
* Previous commits on develop
```

## Example usage

```
/nettt-release major    → Creates a new major release (e.g., v1.0.0 → v2.0.0)
/nettt-release minor    → Creates a new minor release (e.g., v1.0.0 → v1.1.0)
/nettt-release bugfix   → Creates a new bugfix release (e.g., v1.0.0 → v1.0.1)
/nettt-release patch    → Same as bugfix
/nettt-release          → Asks the user which type of release to create
```

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
