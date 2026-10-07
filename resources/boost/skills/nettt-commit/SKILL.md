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
3. If the date doesn't exist yet, create a new section with the date as header
4. Determine where the new entry fits using the decision tree under "Grouping related entries" below
5. Write the summary understandable for clients (no technical jargon)

### Changelog format

The only headings in the file are `# Changelog` (once) and `## YYYY-MM-DD` (per date). All structure below a date is bullet-based. Related entries are grouped as nested bullets under a parent bullet whose text is the subject (page, module, feature), never a description.

```markdown
# Changelog

## YYYY-MM-DD

- Homepage
    - Blok toegevoegd onderaan de pagina
    - Titels gelijk getrokken
    - Probleem opgelost met afbeelding die niet laadde
- Beheer producten
    - Filter op categorie toegevoegd
    - Sorteervolgorde standaard op naam gezet
- Losse wijziging die nergens bij hoort
```

Use 4 spaces for the sub-bullet indent.

### Grouping related entries

Grouping applies **only to the section of today's date**. Do not restructure older dates unless the user explicitly asks (e.g. "combine the work from the past 3 days").

When adding a new entry to today's section, use this decision tree:

1. **Date doesn't exist yet** → create `## {today}` and write the entry as a flat bullet (no nesting).
2. **Entry fits an existing group bullet** (a parent bullet whose subject matches) → append it as a nested sub-bullet at the bottom of that group.
3. **Entry fits an existing *flat* bullet** (same subject as a standalone bullet that isn't a group yet) → promote that flat bullet to a group: replace it with a parent bullet (the subject) containing both the original entry and the new one as nested sub-bullets.
4. **No match** → add as a flat bullet at the bottom of today's section.

Rules:

- Group only when there are **2+ related entries**. A single entry stays a flat bullet — never create a one-item group.
- A parent bullet is **just the subject**, 1-3 words, no trailing colon, no description (e.g. "Homepage", "Beheer producten", "Checkout", "Deployment"). Never "Fixes", "Verbeteringen" or other action words.
- Group bullets come first, flat bullets at the bottom of the date section.
- Chronological order within a group: newest at the bottom.
- When in doubt whether two entries really share a subject → keep them as flat bullets. False grouping is worse than no grouping.
- Restructuring earlier entries from **today** (promoting a flat bullet to a group) is allowed, since they were all added today. Entries under previous dates are never touched.

### Links to the client documentation

If the project has client documentation (a `documentation/manifest.json` exists, see the `nettt-documentation` skill), the changelog is shown inside the CMS as "Wat is er nieuw". Then:

- Every entry about something that has a doc ends with a link to that exact doc, with a relative path from the project root: `- Nieuw blok "Team" voor medewerkers met foto en functie. [Meer info](documentation/03-pagebuilder-en-blokken/blokken/team.md)`
- Check that the linked file exists. If the change is client-visible but has no doc yet, write or update the doc first (nettt-documentation skill), then link it.
- Never link to anything outside `documentation/`.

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
2. Create a concise commit message in **English** — **never in Dutch**. This is a hard rule: commit messages, branch names, and PR titles are always English. Only changelog entries in `changelog.md` use Dutch.
3. The commit message should be descriptive and capture the essence of the changes
4. Do not add a co-author
5. **Skip the changelog update** (step 3) when the changes are not relevant for the client — for example: package updates (`composer.lock`, `package-lock.json`), changelog-only changes, CI/config tweaks, or other internal maintenance. In these cases, commit directly without a changelog entry.

## Step 5: Push to remote

1. Push the changes to the remote repository: `git push`
2. Confirm to the user that the changes have been successfully pushed

## Important notes

- NEVER ask for confirmation before updating the changelog or creating a commit - execute the full workflow automatically
- NEVER ask the user whether to keep, delete, or switch branches — stay on the current branch (with the exception of the automatic `main`/`master` → `develop` switch in Step 1) and leave all other branches untouched
- If there are no changes to commit, report this to the user
- If there are conflicts or the push fails, report the error to the user

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
