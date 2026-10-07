---
name: nettt-fix-errors
description: Fetch live errors for the current Nettt project from the Nettt Errors MCP, plan fixes as todos, advise which errors are easy to fix, execute the chosen fixes with tests to prevent regressions, and offer to commit or release.
license: MIT
metadata:
    author: Nettt
---

# Nettt Fix Errors

This skill is the end-to-end workflow for resolving live production errors in a Nettt project. It pulls errors from the Nettt Errors MCP, turns them into structured todos (same format as [[nettt-add-todo]]), advises which are quick wins, lets the user decide what to fix, implements the fixes with regression tests, and finishes by offering a commit ([[nettt-commit]]) or release ([[nettt-release]]).

## Step 1: Determine the project domain

1. Always **prompt the user for the live domain**. Do not skip this prompt, even when the project looks obvious.
2. Pre-fill the prompt with a **default suggestion**, picked in this order:
   - The current working directory name (the project folder). This is the standard fallback — the folder name is usually already the slug of the live domain (e.g. folder `craithlab` → suggest `craithlab.com`; folder `store-craithlab` → suggest `store.craithlab.com`).
   - Fallback: hostname from `APP_URL` in `.env`.
   - Fallback: `name` field in `composer.json`.
3. The user confirms, edits, or replaces the suggestion before continuing. Project names in the MCP are hostnames (e.g. `craithlab.com`, `store.craithlab.com`). Variants of the same brand are merged on the root label — meaning:
   - **Other extensions** match: `craithlab.com`, `craithlab.nl`, `craithlab.ro`, `craithlab.test`, `craithlab.n3ttt.nl`, etc.
   - **`craithlab` as a subdomain** also matches: `craithlab.example.com`, `staging.craithlab.io`, `store.craithlab.com`, etc.

   Anything with `craithlab` as the root label (or appearing as a subdomain label) counts as the same brand. When it is unclear which variant is the live production host, ask the user.

## Step 2: Fetch the errors

All tools in this skill live on the **Nettt Errors** MCP server. Reference them by their short names (`list-projects`, `list-errors`, `search-errors`, `get-error`, `mark-error-resolved`, `mark-error-archived`, `mark-project-errors-resolved`) — the full tool prefix depends on how the server is connected (e.g. `mcp__nettt-errors__…` locally, `mcp__claude_ai_Nettt_Errors__…` via a claude.ai connector). Match by intent, never hardcode a prefix.

1. Call `list-projects` to verify the project has errors registered.
2. Call `list-errors` with the project name to retrieve open errors. Errors are **bundled per issue**: daily rows of the same underlying bug are collapsed into one entry with a summed count, a first-seen date, and an `also: #…` list of sibling ids.
3. For each error worth fixing, call `get-error` with its id to obtain the full stack trace and context. Pay attention to:
   - The **Summary** block: environment, occurrences with first/last seen, the pre-extracted **first app frame**, runtime (`http`/`queue:Job`/`console:command`), and release commit when available.
   - The **Previously Debugged** section: earlier resolutions of the same or a similar problem, including the resolution note that explains cause and fix. If present, start from that fix.
4. When an error looks familiar, use `search-errors` (searches messages, files, and resolution notes across all statuses) to check whether it was debugged before and how.
5. If there are no open errors, report this to the user and stop.

Older server versions or old rows may lack the newer fields (Summary block, first app frame, notes) — degrade gracefully and fall back to the raw stack trace.

## Step 3: Plan fixes as todos

For each error:

1. Ensure the `prompts/todo/` directory structure exists (see [[nettt-add-todo]] for the exact layout — create it with `.gitkeep` files if missing).
2. Write one todo per error to `prompts/todo/YYYY-MM-DD_fix_error_<short-slug>.md` using the [[nettt-add-todo]] format:
   - **Title** as `# Plan: Fix <short description>`
   - **Context** — the error message, where it occurs, and the suspected cause based on the stack trace
   - **Changes** — detailed technical fix per file with code examples
   - **Files Summary** — table of affected files
   - **Implementation Order** — numbered steps
   - **Verification** — including the regression test that will be added
3. Include the MCP error id in the todo so it can be marked resolved later.

Do not modify any application code in this step — todos only.

## Step 4: Advise and let the user choose

Present a short table to the user with, for each error:

- Error id and one-line summary
- Difficulty estimate: **easy** (single-file fix, obvious cause, low blast radius), **medium** (multi-file or unclear cause), **hard** (architectural change, external dependency, or risky)
- One-sentence reasoning for the estimate
- A recommendation flag for the easy ones

Use the server's metadata in the estimate:

- First app frame points into app code and the fix stays in one file → lean **easy**. No app frame at all (vendor-only trace) → at least **medium**.
- A matching **Previously Debugged** note → likely **easy**: the cause is already known.
- High occurrence count and an old first-seen date → prioritize; a single occurrence on staging → deprioritize or suggest archiving.
- Check the **Release** commit: if the error predates the currently deployed release, verify it still occurs before diagnosing.
- Errors sharing a `Related`/`also:` bundle or an obvious root cause → propose one combined fix.

Then ask the user which errors to fix. Accept:

- A list of ids
- "all easy"
- "all"
- "none"

Do not start implementing until the user has answered.

## Step 5: Execute the chosen fixes

For each chosen error, in order:

1. Implement the fix as described in its todo. Follow the project's coding standards (Laravel/PHP projects → use the spatie-laravel-php-standards skill; strict types, final classes, etc.).
2. Write a regression test that **fails without the fix and passes with it**. Prefer Pest. The test must specifically guard against the exact error reported by the MCP, not a generic happy-path test.
3. Run the project's test suite (`./vendor/bin/pest` or the project's documented command). All tests must pass before moving on.
4. For Laravel/Statamic consumer projects, run `php artisan optimize:clear && php artisan optimize` after the code change.
5. Move the corresponding todo file from `prompts/todo/` to `prompts/_finished/`.
6. Keep the error id for the wrap-up step (step 6) — do not mark it resolved yet.

If a fix turns out to be harder than estimated or the test cannot be written without major refactoring, stop and report back to the user before continuing with the rest.

## Step 6: Wrap up in the Nettt Errors MCP

Before thinking about commit or release, close out the errors in the MCP.

1. Print an overview per error first:
   - Error id and summary
   - Files changed
   - Test(s) added
   - Proposed MCP action: **resolved**, **archived**, or **leave open**
2. Ask the user whether the errors may be wrapped up via the MCP, using this logic:
   - **Always pass a resolution note** when resolving: one or two sentences with the root cause, the fix, and the commit reference (`note` parameter on `mark-error-resolved`). Errors with a note are kept permanently and power the "Previously Debugged" hints on future similar errors — this is the team's debugging knowledge base.
   - **Resolve all at once** — if every error from step 4 is fixed and tested, use bulk handling: call `mark-error-resolved` per fixed id (with its note) in one pass, treating it as a single confirmation. `mark-error-resolved` also resolves the bundled sibling rows of the same issue by default (`include_related`), so one call per issue is enough. If literally every open error of the project is fixed, `mark-project-errors-resolved` clears them in a single bulk call (no notes; prefer per-issue resolves when notes matter).
   - **Tick off individually** — if there is a mix of fixed and unfixed errors, ask per open error what to do and only mark the confirmed ones resolved.
   - **Archive** — errors that were not fixed and that the user considers unimportant (e.g. noise, one-off third-party hiccups, outdated reports) can be archived via `mark-error-archived`. When in doubt, ask explicitly whether it really may be removed, because archived errors disappear from the overview.
   - **Leave open** — anything not resolved or archived stays open in the MCP.
3. Only execute the MCP actions after the user agrees. Never mark anything resolved whose fix has not been implemented and tested.

## Step 7: Commit or release

After wrapping up in the MCP:

1. Ask which follow-up is desired:
   - **Commit** — run the [[nettt-commit]] workflow
   - **Release** — run the [[nettt-release]] workflow (default `bugfix`; suggest `minor` if the fixes meaningfully change behavior)
   - **Nothing yet** — leave the changes in place so the user can review them

Never commit or release without explicit confirmation.

## Important notes

- Never invent error ids — only act on errors actually returned by the MCP.
- Never mark an error resolved before its fix is implemented, tested, and the test passes.
- All code, commit messages, test names, and todo content are in English. Dutch is only used for changelog entries (handled by [[nettt-commit]]).
- If multiple errors share an obvious root cause, say so in the advice step and propose a single combined fix instead of duplicating work.
- If you cannot reproduce the error from the stack trace alone, say so in the difficulty estimate rather than guessing.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
