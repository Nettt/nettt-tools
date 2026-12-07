---
name: nettt-tickets-deliver
description: 'Deliver tickets whose work is reviewed and merged on develop: from "ready for release" to closed tickets and an informed client. Takes a client''s open control tickets ("Controle: ... (#NNN)") or one or more ticket numbers, collects them with their main tickets from the Nettt MCP, checks that each was reviewed with a security result (nettt-tickets-review), keeps a living Artifact page up to date, checks the spec for side effects, releases, deploys (Envoyer on vm06, nettt-vm05-gitdeploy on vm05), verifies live, completes the tickets with user-chosen hours and drafts the client mail. Does not review. Use for "lever de tickets van <klant> op", "oplevering #941", "release en sluit de controletickets", "neem de controletickets van <klant> door", or /nettt-tickets-deliver.'
license: MIT
metadata:
    author: Nettt
---

# Nettt Tickets Deliver

A **delivery round**: reviewed work on `develop` goes live, is verified, the tickets are closed with hours and the client gets a mail. The user is the product owner; you check, release, verify, close and report. The user follows along on a **living page** (a claude.ai Artifact) that you update after every step.

The ticket skills follow a ticket's life: `nettt-tickets-intake` (mail to planned ticket), `nettt-tickets-start` (doing the work), `nettt-tickets-review` (checking the work, fixing what is wrong, ends at "ready for release"), `nettt-tickets-deliver` (this one) and `nettt-tickets-report` (daily plan). This skill does **not** review: work that was not reviewed goes back to `nettt-tickets-review` first.

Talk to the user in Dutch. Code, commit messages and ticket comments are in English unless noted; changelog entries and client mail are Dutch.

## Hard rules

1. The **spec** in the main ticket is the source of truth. A control ticket describes what was built; the main ticket says what was asked.
2. No reviewing and no fixing inside this skill. A ticket without a finished review goes back to `nettt-tickets-review`; a blocking problem found in the spec gate goes back to review or the developer.
3. Every claim you put to the user is **verified** by you first: open the file, run the test, query the data.
4. One question at a time. Never batch decisions.
5. Explicit go from the user before each of: merging to `main` (release), deploying, completing a ticket or booking hours. Mail is only ever a draft, never sent.
6. Production is read-only. Never log in to a production CP, never write production data.

## Where it runs

- **In the client's project** (the normal case): do everything from here.
- **From the client folder in the Obsidian vault**: this session stays the orchestrator (tickets, living page, questions, ticket comments, mail). Every code step (2, 5 to 7) runs in the client's project through an agent in that project's own Solo project (`mcp__solo__list_projects`, then `mcp__solo__spawn_agent` + `mcp__solo__send_input`), briefed with the text of the steps and references below. The agent that did the review for `nettt-tickets-review` can be reused. Never edit the project's code from the vault session.

## Tools and skills

- Nettt MCP (`nettt-mcp-tools`): `tickets-search-tickets-tool`, `tickets-get-ticket-tool`, `tickets-add-comment-tool`, `tickets-complete-task-tool`, the `email-*` tools through `nettt-mail`. Match tool names by intent; the prefix depends on how the server is connected.
- `Artifact` tool (quickstart, publish, read), `AskUserQuestion`. Without `AskUserQuestion`, ask the same single question as plain text. Without the `Artifact` tool, keep the same structure as a Markdown file outside the repo and show its overview table in the chat after every step.
- Skills: `nettt-tickets-review` (only to send work back to), `nettt-commit`, `nettt-release`, `nettt-vm05-gitdeploy` (vm05 only), `nettt-mail` (which applies `nettt-fix-writing-style`).

## Step 1: Collect the tickets

The round starts from one of two inputs:

- **A client** ("lever de controletickets van <klant> op"): `tickets-search-tickets-tool` with the client name and `status: active`. Control tickets are titled `Controle: ... (#NNN)`, where `#NNN` is the main ticket. Also note main tickets waiting on `Controle (#NNN)`.
- **Ticket numbers** ("oplevering #941 en #942"): the given tickets, usually normal tickets a colleague carried out. A given control ticket brings its main ticket along.

Then:

1. Determine the client: from the request or the tickets, otherwise suggest the project folder name and let the user confirm.
2. Read every ticket and its main ticket (if any) in full with `tickets-get-ticket-tool`, comments included. Take the spec from the main ticket (for a normal ticket: the ticket itself) and any later agreements from the comments. From a control ticket also take the report link, the branch and the merge commit on `develop`.
3. Mark a ticket **unclear** when any of these holds: the work is not on `develop` (no branch, no merge commit, nothing to find in `git log`); there is no spec, or the spec contradicts what was built; the ticket or its comments say the work is unfinished, blocked or waiting on the client; a comment holds an open question nobody answered. An unclear ticket is not taken into the round: it stays open untouched, and you name the reason.
4. Show the list (number, title, main ticket, author, clear or unclear with reason) and ask with one `AskUserQuestion` (`multiSelect`) which clear tickets go into this round. Recommend all clear ones. Unclear ones are not offered as options. When the user gave the ticket numbers themselves and all are clear, skip the question.

Done when: the round's tickets are chosen, and for each you hold the spec, the branch or commits on `develop`, and the main ticket if any.

## Step 2: Prepare the repository and determine the server

1. `git switch develop && git pull`, then `git describe --tags --abbrev=0` and `git log --oneline --merges <tag>..develop`.
2. Map every unreleased merge to a ticket in the round. A release ships all of `develop`, so two kinds of merge need a decision in step 4: a merge without a ticket, and the merge of a ticket left out of this round. List each as its own row on the living page.
3. Determine the server. Production domain: from the ticket, the review report or `REMOTE_SITE_FOLDER` in `.env`; ask when unknown. `dig +short <domain>`: `78.41.77.211` is **vm05**, `78.41.77.212` is **vm06**. A project's own deploy notes in `CLAUDE.md` / `AGENTS.md` win. Another address: ask the user how this site is deployed and stop until you know.

Done when: every unreleased merge on `develop` is linked to a ticket or flagged, and the server is known.

## Step 3: Open the living page

Create the page now, so the user can follow from the start. Run `Artifact` `action: "quickstart"` with `intent: "other"`, then build the page from `references/living-page.md`. Every chosen ticket starts on `Wacht`; tickets left out get `Niet meegenomen` with their reason. Give the user the link.

Update the page after every answer, every status change and every finished step for the rest of the round, following the update rules in that reference.

## Step 4: Review gate

Per ticket, the work counts as **reviewed** when either holds:

- `_bestanden/controle/<ticket>/rapport.md` exists in the project (for several tickets in one review the folder is `<ticket1>-<ticket2>/`; look for a folder name that contains the number) and its section "Beslissingen nodig" has no open decision. A decision is open unless the report, the ticket or the user records the answer. When in doubt, ask the user.
- The user says the work was reviewed (another way, or by themselves). Note that on the page.

**A review without a security result is not a finished review.** The report must have its section "Beveiliging": which inputs the reviewer attacked with which payload, and what came back ("niets gevonden" lists what was tried). This holds for every ticket whose diff adds or changes input, output, a route, an upload, a query or a permission, and equally when the user reviewed it themselves: ask what was attacked. Missing: the ticket is `Review nodig`, like any unreviewed ticket.

Read each report you find: its verdict, what the reviewer fixed (branches, commits) and its section "Voor de klant" (the basis for the client mail in step 9). Check that the reviewer's fixes are merged on `develop`.

Not reviewed, no security result, or a decision still open: the ticket gets `Review nodig` on the page. Tell the user to run `nettt-tickets-review` for it first; do not review it here. Its code is on `develop`, so it blocks the release until it is reviewed, unless the user leaves it out of the round: it then stays open, untouched, and its merge becomes a flagged merge like the ones below.

Then ask the user, one question each, about every merge flagged in step 2 (no ticket, or a ticket left out of the round). Options: have it reviewed first with `nettt-tickets-review` and postpone the release, revert it on `develop` before the release, or ship it as is because the user vouches for it.

Done when: every ticket in the round is `Gereviewd` with a security result, and every flagged merge has a decision. When a ticket still needs review, stop the round here, say so in the wrap-up (step 10) and resume from this step once the review is done.

## Step 5: Spec gate before release

A short check, not a review. Lay every spec next to the code that will ship (`git diff <tag>..develop`). Look in particular for side effects the spec warns about and the code now triggers: mails, automations, webhooks, external syncs, invoices, stock. Commands that backfill or touch historical records are the classic case. Example: a MailBlue spec warned that every order with `source=1` starts a purchase-mail automation; a backfill command that created those orders would have mailed customers weeks after their purchase.

- Matches the spec: note it on the page.
- A deviation that does not block (cosmetic, already agreed in a comment): note it and ask the user whether it may ship.
- A **blocking** problem (a side effect the spec warns about, data loss, behaviour against the spec): stop. Do not fix it here. Put it on the page, set the ticket to `Terug naar review`, and send it back with a short description: to `nettt-tickets-review`, or as a comment on the ticket for the developer (with the user's go). The ticket leaves this release; if its code is already on `develop`, the user decides between revert and postponing the release.

Done when: for every ticket in the round you can state "matches the spec" or name the deviation and the user's decision on it. Those tickets are `Klaar voor release`.

## Step 6: Changelog, release and deploy

1. Add the Dutch, client-facing entries to today's section of `changelog.md` (format of `nettt-commit`). Open questions for the client go first: a `- Vragen` bullet with each question as a sub-bullet (4 spaces). Commit through `nettt-commit`.
2. Ask the user for the go and the release type (minor or bugfix), then run `nettt-release`. A release-gate agreement in the project's `CLAUDE.md` / `AGENTS.md` wins over the skill's default.
3. Deploy:
   - **vm06**: Envoyer deploys on push to `main`. Nothing to do here; step 7 checks it.
   - **vm05**: run `nettt-vm05-gitdeploy` with the **previous** release tag (the one from step 2) as the base, so the bundle holds everything in this release. The user uploads by hand over FTP. Relay each step to the user: which folder to upload, which paths from `deleted.txt` / `renames.txt` to remove on the server, and anything the project needs after upload (migrations, cache clear) as the project documents it. Wait until the user confirms the upload is done.

## Step 7: Verify live

Mandatory: follow `references/live-verification.md`, the section for the server. Set the tickets to `Live` once their check passed.

## Step 8: Close the tickets

Per ticket, in this order (`references/closing.md` has the comment template):

1. `tickets-add-comment-tool`: internal comment with the review it relied on, release, deploy, live check, caveats, and what still has to be checked after go-live. Comments on completed tickets are refused, so this comes first.
2. `tickets-complete-task-tool` without `hours_confirmed`: get the estimate, registered hours and suggestion.
3. Show the hours of all tickets to the user and let them choose; the user often books less than the estimate.
4. `tickets-complete-task-tool` with the chosen `hours` and `hours_confirmed: true`.

Main tickets waiting on `Controle (#NNN)`: put them to the user as well and close them the same way.

## Step 9: Closing mail to the client

Run `nettt-mail` for a draft in the sender's mailbox; never send. Start from the "Voor de klant" sections of the review reports when present. Derive greeting and tone from the client's latest mails. Structure in `references/closing.md` → "Client mail". Later changes go through `email-update-draft-tool` with the full body, signature included.

## Step 10: Wrap up in the chat

Report in Dutch: the version now live and on which server, which tickets are closed with how many hours, which were left out or sent back and why, open points (for the client and for us), and the links to the living page and the mail draft. Mark the Afronding block on the page as complete.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
