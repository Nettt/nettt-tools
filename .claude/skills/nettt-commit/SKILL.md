---
name: nettt-commit
description: Commit workflow for Nettt projects. Adds a changelog entry, commits all changes, and pushes to the remote repository.
---

# Nettt Commit Workflow

Execute the following steps when this skill is invoked:

## Step 1: Check the current branch

1. Check the current branch: `git branch --show-current`
2. **NEVER commit directly to `main` or `master`**
3. If on `main` or `master`:
   - Check if a `develop` branch exists: `git branch --list develop`
   - If `develop` exists, switch to it: `git checkout develop`
   - If `develop` doesn't exist, create it: `git checkout -b develop`
4. If on any other branch (feature branch, develop, etc.), stay on that branch

## Step 2: Analyze the changes

1. Run `git status` to see which files have been modified
2. Run `git diff` to understand the content of the changes
3. Create a short, client-friendly summary of the work in **Dutch**

## Step 3: Update the changelog

1. Open `changelog.md` in the project root directory
2. Look for the current date in format `YYYY-MM-DD`
3. If the date already exists, add the new entry as a bullet point **at the bottom** of existing entries for that date
4. If the date doesn't exist yet, create a new section with the date as header
5. Write the summary as a bullet point, understandable for clients (no technical jargon)

### Changelog format

```markdown
## YYYY-MM-DD

- [Short, client-friendly description of the change]
```

### Guidelines for changelog entries

- Write in **Dutch**
- Keep it short and concise (1-2 sentences max)
- Focus on what the change means for the user/client, not on technical details
- Avoid technical terms where possible
- **Do NOT prefix entries with labels** like "Fix:", "Bugfix:", "New:", "Nieuw:", "Aangepast:", "Edit:", "Update:", or similar. Just describe the change directly.
- Examples:
  - Good: "Gemiddelde orderwaarde en aantal producten per bestelling toegevoegd aan het maandoverzicht"
  - Good: "Probleem opgelost waarbij de zoekfunctie niet werkte op mobiel"
  - Bad: "Nieuw: gemiddelde orderwaarde toegevoegd aan het maandoverzicht"
  - Bad: "Fix: zoekfunctie werkte niet op mobiel"
  - Bad: "Refactored DashboardService getMonthlyRevenue method with subquery join"

## Step 4: Commit the changes

1. Stage all modified files: `git add -A`
2. Create a concise commit message in **English**
3. The commit message should be descriptive and capture the essence of the changes
4. Do not add a co-author
5. **Skip the changelog update** (step 3) when the changes are not relevant for the client — for example: package updates (`composer.lock`, `package-lock.json`), changelog-only changes, CI/config tweaks, or other internal maintenance. In these cases, commit directly without a changelog entry.

## Step 5: Push to remote

1. Push the changes to the remote repository: `git push`
2. Confirm to the user that the changes have been successfully pushed

## Important notes

- NEVER ask for confirmation before updating the changelog or creating a commit - execute the full workflow automatically
- If there are no changes to commit, report this to the user
- If there are conflicts or the push fails, report the error to the user
