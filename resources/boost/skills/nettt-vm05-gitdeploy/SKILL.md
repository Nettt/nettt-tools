---
name: nettt-vm05-gitdeploy
description: Collects all changes since the latest release into a /deploy directory in the project root, ready to upload to the server via FTP. Use this skill when the user asks for a deploy bundle, FTP upload package, or wants to collect changes since the latest release.
---

# Nettt Gitdeploy (vm05)

This skill bundles the `gitdeploy.sh` script and uses it to collect all changes since the latest release into a `deploy/` directory in the project root. Useful for (older) projects without automated deployment, where changes have to be uploaded manually via FTP.

## When to use this skill

- The user asks for a "deploy", "deploy bundle", or "FTP package"
- The user wants to "collect changes since the latest release"
- The user wants to prepare files to manually upload to a server

## Steps

### Step 1: Check for uncommitted changes

1. Run `git status` to check whether there are any uncommitted changes.
2. If there are pending changes:
   - Inform the user.
   - Invoke the `/nettt-commit` skill to commit and push all changes first.
   - Wait for the commit to finish before continuing.
3. Only then continue to the next step — otherwise uncommitted changes will not be included in the deploy bundle.

### Step 2: Determine the base (latest release)

1. Get the latest release tag:
   ```bash
   git describe --tags --abbrev=0
   ```
2. If no tag exists, ask the user to provide a commit/tag/branch.
3. Confirm with the user which base will be used before continuing.

### Step 3: Clean up any old `gitdeploy.sh` script

1. Check whether a `gitdeploy.sh` (or `git-deploy.sh`) file exists in the project root.
2. If so: delete the file. The script bundled with this skill is the canonical version, and a standalone copy in the root is redundant and likely to become outdated.
3. Report to the user which file was removed.

### Step 4: Make sure `/deploy` is in `.gitignore`

1. Read `.gitignore` in the project root.
2. Check whether `/deploy` (or an equivalent like `deploy/`) is already excluded.
3. If not, add a line:
   ```
   /deploy
   ```
4. If there is no `.gitignore` yet, create one with this line.

### Step 5: Run the gitdeploy script

1. The script is bundled with this skill under `scripts/gitdeploy.sh`.
2. Make the script executable and run it from the project root, with the release tag as argument:
   ```bash
   bash .ai/skills/nettt-vm05-gitdeploy/scripts/gitdeploy.sh <release-tag>
   ```
3. As part of the run, the script first builds the frontend locally (`npm ci`/`npm install` + `npm run build`) so the compiled assets can be uploaded too. vm05 struggles with recent npm versions, so the build happens locally and the output ships with the bundle. The build is skipped automatically when there is no `package.json` or no `"build"` script, and can be disabled with `GITDEPLOY_BUILD=0`.
4. The script creates a `deploy/` directory in the current working directory containing:
   - All changed/added files since the release (directory structure preserved)
   - The frontend build output (see "Important notes" below), even though it is usually git-ignored
   - `deleted.txt` with deleted paths (to remove manually via FTP)
   - `renames.txt` with renamed files (old paths remain on the server)

### Step 6: Report to the user

1. Show how many files were copied and how many were skipped (excluded).
2. Point out `deleted.txt` and `renames.txt` if they exist — the user has to clean up those paths on the server manually.
3. Confirm that the contents of `deploy/` are ready to be uploaded via FTP.

## Important notes

- **Frontend build output is included.** Since vm05 cannot run recent npm versions, the script builds locally and copies the result into the bundle even though it is usually git-ignored (so it never shows up in the `git diff`). Two mechanisms cover the common stacks, configurable at the top of `scripts/gitdeploy.sh`:
  - `BUILD_OUTPUT_DIRS` (default `public/build`) — copied **in full**. Vite uses content-hashed filenames and only rewrites changed chunks, so the whole directory has to ship to keep the `manifest.json` and every referenced asset complete.
  - `BUILD_SCAN_DIR` (default `public`) — after the build, any file in here that is newer than the build marker is added too. This catches Laravel Mix output (`public/css`, `public/js`, `public/mix-manifest.json`) and similar setups without a single self-contained output directory.
  - Set `GITDEPLOY_BUILD=0` to skip the build entirely (e.g. for a backend-only change).
- The script automatically clears the `deploy/` directory if it already exists.
- Deleted and renamed files are **not** automatically removed on the server — they are only reported in `deleted.txt` / `renames.txt`.
- Always run the script from the project root, not from a subdirectory.
- Prevent the `deploy/` directory from accidentally being committed — that's why step 4 (`.gitignore`) is required.
- The script applies a hard-coded exclude list to keep AI/editor/tooling files (e.g. `.ai/`, `.claude/`, `.gemini/`, `.cursor/`, `.idea/`, `.vscode/`, `prompts/`, `tests/`, `boost.json`, `.mcp.json`, `repomix.*`, `phpunit.xml`, `pint.json`) out of the deploy bundle, even if they are tracked in git. AI context files in the project root (`CLAUDE.md`, `GEMINI.md`, `AGENTS.md`) are also excluded — but only at the root. Markdown documentation inside subdirectories (e.g. `documentation/*.md`, `changelog.md`) is always included. The full exclude list lives at the top of `scripts/gitdeploy.sh` (`EXCLUDE_DIRS`, `EXCLUDE_FILES`).

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
