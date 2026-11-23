---
name: nettt-tickets-check
description: 'Walk through a client''s open control tickets ("Controle: ... (#NNN)") with the user, from first read to closed tickets. Collects the control tickets and their main tickets from the Nettt MCP, reviews the unreleased work critically with parallel subagents, asks the user one decision at a time while keeping a living Artifact page up to date, builds the agreed fixes in worktrees, checks the original spec, releases, verifies live, completes the tickets with confirmed hours and drafts the closing client mail. Use for "neem de controletickets van <klant> door", "controleronde", "check de controle tickets", or /nettt-tickets-check.'
license: MIT
metadata:
    author: Nettt
---

# Nettt Tickets Check

A **control round**: every open control ticket of one client goes from "work is merged on `develop`" to "live, verified, ticket closed, client informed". The user is the product owner; you review, ask, build, release and report. The user follows along on a **living page** (a claude.ai Artifact) that you update after every answer.

Talk to the user in Dutch. Code, commit messages, subagent briefs and ticket comments are in English unless noted; changelog entries and client mail are Dutch.

## Hard rules

1. The **spec** in the main ticket is the source of truth. A control ticket describes what was built; the main ticket says what was asked.
2. Every claim you put to the user is **verified** by you first: open the file, run the test, query the data. Subagent findings are leads, not facts.
3. One question at a time. Never batch decisions.
4. Explicit go from the user before each of: mutating production data, merging to `main` (release), completing a ticket or booking hours. Mail is only ever a draft.
5. Production data is read-only. Local data may be refreshed from production only after the user agrees, because it overwrites the local database.

## Where it runs

- **In the client's project** (the normal case): do everything from here.
- **From the client folder in the Obsidian vault**: this session stays the orchestrator (tickets, living page, questions, ticket comments, mail). Every code step (2, 4, 6 to 9) runs in the client's project through an agent in that project's own Solo project (`mcp__solo__list_projects`, then `mcp__solo__spawn_agent` + `mcp__solo__send_input`), briefed with the same text as the references below. Never edit the project's code from the vault session.

## Tools and skills

- Nettt MCP (`nettt-mcp-tools`): `tickets-search-tickets-tool`, `tickets-get-ticket-tool`, `tickets-add-comment-tool`, `tickets-complete-task-tool`, the `email-*` tools through `nettt-mail`. Match tool names by intent; the prefix depends on how the server is connected.
- `Artifact` tool (quickstart, publish, read), `AskUserQuestion`, `Agent` (with `isolation: "worktree"` for fixes). Without `AskUserQuestion`, ask the same single question as plain text. Without the `Artifact` tool, keep the same structure as a Markdown file outside the repo and show its overview table in the chat after every answer.
- Skills: `nettt-prepare`, `nettt-commit`, `nettt-release`, `nettt-mail` (which applies `nettt-fix-writing-style`).

## Step 1: Collect the tickets

1. Determine the client: from the request, otherwise suggest the project folder name or the `APP_URL` host and let the user confirm.
2. `tickets-search-tickets-tool` with the client name and `status: active`. Control tickets are titled `Controle: ... (#NNN)`, where `#NNN` is the main ticket. Also note main tickets waiting on `Controle (#NNN)`.
3. Read every control ticket and its main ticket in full with `tickets-get-ticket-tool` (comments included). Control tickets usually come from Sjeng (the AI colleague) or another colleague. From each control ticket take: the report link, the branch, the merge commit on `develop`, and the "Eerst controleren" list. From each main ticket take the spec and any later agreements in its comments.
4. Mark a control ticket **unclear** when any of these holds: the branch or merge commit is missing or not on `develop`; the main ticket has no spec, or the spec contradicts what was built; the ticket or its comments say the work is unfinished, blocked or waiting on the client; a comment holds an open question nobody answered. An unclear ticket is not taken into the round: it stays open untouched, and you name the reason.
5. Show the list (number, title, main ticket, author, clear or unclear with reason) and ask with one `AskUserQuestion` (`multiSelect`) which clear tickets go into this round. Recommend all clear ones. Unclear ones are not offered as options.

Done when: the user chose the tickets for this round, and for each chosen ticket you hold its main ticket's spec, report link, branch, merge commit and check list.

## Step 2: Prepare the repository

1. `git switch develop && git pull`, then `git describe --tags --abbrev=0` and `git log --oneline --merges <tag>..develop`.
2. Map every unreleased merge to a control ticket. A release ships all of `develop`, so two kinds of merge need a decision from the user in step 5: a merge without a control ticket, and the merge of a ticket left out of this round (unclear or not chosen). List each as its own row on the living page; the options are to review it along, to revert it on `develop` before the release, or to postpone the release.
3. Read each report with `Artifact` `action: "read"`. Reports carry base64 screenshots; use only the text.

Done when: every unreleased merge on `develop` is linked to a ticket or flagged as unlinked.

## Step 3: Open the living page

Create the page now, so the user can follow from the start. Run `Artifact` `action: "quickstart"` with `intent: "other"`, then build the page from `references/living-page.md`. Every chosen ticket starts on `Wacht`; tickets left out get `Niet meegenomen` with their reason. Give the user the link.

Update the page after every answer, every status change and every finished step for the rest of the round, following the update rules in that reference.

## Step 4: Critical review

1. Review the first (or largest) ticket yourself, so the user can start answering while the others run.
2. Review the rest with read-only subagents in parallel, two or three tickets per agent, briefed with `references/subagent-briefs.md` → "Review brief". Set those tickets to `In review`.
3. **Verify** every finding before it goes on the page: open the file and line, check whether a test already covers it, rerun what the agent ran. Drop or correct what does not hold, and say so on the page.

Done when: every ticket has findings marked `kritiek`, `waarschuwing` or `ok`, each one verified by you, and a list of open decisions for the user.

## Step 5: Decisions, one question at a time

Ask with `AskUserQuestion`, one question per call:

- Self-contained: ticket number, what you found (with `file:line` or data), and why it matters.
- Recommended option first, labelled `(Recommended)`. Each option states its concrete consequence (what changes for the client, what it costs, what it risks).
- Critical: give your real recommendation, also when it is "this needs a fix before release".
- A free-text answer that can be read two ways: put your interpretation back in a confirmation question before acting on it.
- When the user corrects a fact mid-round, check the code or data first, then continue from what is true.
- Questions about production data: the local database is often stale. Offer to refresh it (`nettt-prepare` without media, or `php artisan nettt:pull database`) and query read-only afterwards.

After each answer: record question and answer under "Beslissingen", turn it into concrete actions under "Acties voor de release", set the ticket's status (`Akkoord` or `Fixes nodig`) and update the page.

Done when: every ticket is `Akkoord` or `Fixes nodig` with all its actions written down.

## Step 6: Build the fixes

1. Group the actions into disjoint sets of files. One subagent per set, with `isolation: "worktree"`, briefed with `references/subagent-briefs.md` → "Fix brief" and the current `develop` sha.
2. You write `changelog.md` yourself; agents leave it alone.
3. Merge each branch into `develop` with `--no-ff`. After every merge: run migrations and the related tests. After the last merge: run the full suite, because separate branches can break each other once combined.
4. Set the tickets to `Fixes op develop`.

Done when: all actions are on `develop`, the full suite is green, and the worktrees and fix branches are removed.

## Step 7: Spec check before release

Lay every main ticket's spec next to the decisions and the code that will ship. Look in particular for side effects the spec warns about and the code now triggers: mails, automations, webhooks, external syncs, invoices, stock. Commands that backfill or touch historical records are the classic case. Example: a MailBlue spec warned that every order with `source=1` starts a purchase-mail automation; a backfill command that created those orders would have mailed customers weeks after their purchase.

Done when: for every main ticket you can state "matches the spec" or name the deviation and the user's decision on it.

## Step 8: Changelog and release

1. Add the Dutch, client-facing entries to today's section of `changelog.md` (format of `nettt-commit`). Open questions for the client go first: a `- Vragen` bullet with each question as a sub-bullet (4 spaces).
2. Ask the user for the go and the release type (minor or bugfix), then run `nettt-release`. A release-gate agreement in the project's `CLAUDE.md` / `AGENTS.md` wins over the skill's default.

## Step 9: Verify live

Mandatory: follow `references/live-verification.md`. Envoyer finished on the release commit, `current` on vm06 is the new release, new migrations ran, and one non-destructive smoke test per ticket passed. Set the tickets to `Live`.

## Step 10: Close the tickets

Per control ticket, in this order (`references/closing.md` has the comment template):

1. `tickets-add-comment-tool`: internal comment with decisions, commits and release, caveats, and what still has to be checked after go-live. Comments on completed tickets are refused, so this comes first.
2. `tickets-complete-task-tool` without `hours_confirmed`: get the estimate, registered hours and suggestion.
3. Show the hours of all tickets to the user and let them choose; the user often books less than the estimate.
4. `tickets-complete-task-tool` with the chosen `hours` and `hours_confirmed: true`.

Main tickets waiting on `Controle (#NNN)`: put them to the user as well and close them the same way.

## Step 11: Closing mail to the client

Run `nettt-mail` for a draft in the sender's mailbox; never send. Derive greeting and tone from the client's latest mails. Structure in `references/closing.md` → "Client mail". Later changes go through `email-update-draft-tool` with the full body, signature included.

## Step 12: Wrap up in the chat

Report in Dutch: the versions now live, which tickets are closed with how many hours, which were left out and why, open points (for the client and for us), and the links to the living page and the mail draft. Mark the Afronding block on the page as complete.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
