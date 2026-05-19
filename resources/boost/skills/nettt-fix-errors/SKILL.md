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

1. Call `mcp__claude_ai_Nettt_Errors__list-projects` to verify the project has errors registered.
2. Call `mcp__claude_ai_Nettt_Errors__list-errors` with the project name to retrieve open errors.
3. For each error worth fixing, call `mcp__claude_ai_Nettt_Errors__get-error` with its id to obtain the full stack trace and context.
4. If there are no open errors, report this to the user and stop.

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
   - **Resolve all at once** — if every error from step 4 is fixed and tested, use bulk handling: sweep through all fixed ids in one pass and call `mcp__claude_ai_Nettt_Errors__mark-error-resolved` per id. Treat this as a single confirmation, not one per error.
   - **Tick off individually** — if there is a mix of fixed and unfixed errors, ask per open error what to do and only mark the confirmed ones resolved.
   - **Archive** — errors that were not fixed and that the user considers unimportant (e.g. noise, one-off third-party hiccups, outdated reports) can be archived via `mcp__claude_ai_Nettt_Errors__mark-error-archived`. When in doubt, ask explicitly whether it really may be removed, because archived errors disappear from the overview.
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
