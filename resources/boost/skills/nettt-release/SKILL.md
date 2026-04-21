---
name: nettt-release
description: Creates a new major, minor, or bugfix release using git-flow style branching. Creates visible merge commits for proper branch visualization in tools like Sourcetree.
---

# Nettt Release Workflow (Git-Flow Style)

Execute the following steps when this skill is invoked. This workflow creates proper merge commits for visible branching in git visualization tools.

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
   - Invoke the `/nettt-commit` skill to commit all changes first don't ask for permission just use it
   - Wait for the commit to complete before continuing

## Step 4: Create a release branch

1. Create and checkout the release branch from develop:
   ```bash
   git checkout -b release/<version> develop
   ```
   Example: `git checkout -b release/v1.12.0 develop`

2. This branch is where any last-minute release preparations can be made

## Step 5: Check for other branches (cleanup)

1. List all local branches: `git branch`
2. Protected branches (never ask about these): `main`, `master`, `develop`, `dev`, and the current `release/*` branch
3. If there are other branches besides protected ones:
   - List the branches to the user
   - Ask what to do with each branch: **Keep**, **Delete**, or **Other**
   - Only delete branches if the user explicitly confirms
4. Clean up remote tracking branches: `git fetch --prune`

## Step 6: Merge release branch into main (with merge commit)

1. Checkout main: `git checkout main`
2. Pull latest: `git pull origin main`
3. Merge the release branch with `--no-ff` to create a merge commit:
   ```bash
   git merge --no-ff release/<version> -m "Merge branch 'release/<version>'"
   ```
   Example: `git merge --no-ff release/v1.12.0 -m "Merge branch 'release/v1.12.0'"`

## Step 7: Create the release tag on main

1. Create an annotated tag on main:
   ```bash
   git tag -a <version> -m "Release <version>"
   ```
   Example with prefix: `git tag -a v1.12.0 -m "Release v1.12.0"`

## Step 8: Merge tag back into develop (with merge commit)

1. Checkout develop: `git checkout develop`
2. Merge the tag with `--no-ff` to create a merge commit:
   ```bash
   git merge --no-ff <tag> -m "Merge tag '<version>' into develop"
   ```
   Example: `git merge --no-ff v1.12.0 -m "Merge tag 'v1.12.0' into develop"`

## Step 9: Delete the release branch

1. Delete the local release branch:
   ```bash
   git branch -d release/<version>
   ```

## Step 10: Push everything to remote

1. Push main with the merge commit: `git push origin main`
2. Push the tag: `git push origin <tag>`
3. Push develop with the merge commit: `git push origin develop`

## Step 11: Confirm the release

Report to the user:
- The new version number
- Confirmation that the release was pushed successfully
- Note that proper merge commits were created for branch visualization

## Important notes

- Always use `--no-ff` for merges to create merge commits (this creates the visible branching)
- Always use semantic versioning (MAJOR.MINOR.PATCH)
- Detect the version prefix convention from existing tags
- If there are no previous tags, default to 'v' prefix and start from v1.0.0 for major, v0.1.0 for minor, or v0.0.1 for bugfix
- NEVER force push or rewrite history on main/master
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
