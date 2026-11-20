# Subagent briefs

Fill in every `<placeholder>`. A subagent knows only what is in its brief: paste the spec and the check list, do not point at the ticket.

## Review brief

Read-only. Use the `Agent` tool without worktree isolation; two or three tickets per agent.

```text
You are reviewing finished work in <project path> before it is released. You change nothing:
no edits, no commits, no branch switches, no writes to any database. Tests run only against
the project's test configuration (SQLite :memory: or whatever phpunit.xml sets); never run
migrate:fresh, migrate:refresh, db:wipe or db:seed against a real database.

Read CLAUDE.md / AGENTS.md and .ai/rules (if present) first for the project's conventions.

Tickets to review:

## Control ticket #<nr> (main ticket #<main nr>)
Spec from the main ticket (this is what the client asked for, it is leading):
<spec text, plus later agreements from the main ticket's comments>

What was built (from the control ticket and its report):
<summary>
Branch: <branch>  Merge commit on develop: <sha>
Diff: git diff <sha>^1 <sha>
"Eerst controleren" list from the control ticket:
<items>

(repeat per ticket)

For each ticket:
1. Read the full diff and the code around it. Check every "Eerst controleren" item and say
   explicitly what you found for each one.
2. Compare the behaviour with the spec. Look hard for side effects the spec warns about:
   mails, automations, webhooks, external syncs, anything a command or job triggers on
   existing records.
3. Run the tests that cover the change, and say which ones you ran and the result. Note
   behaviour that has no test.

Report per ticket:
- Findings: severity (kritiek / waarschuwing / ok), file:line, what is wrong, the risk for
  the client, a suggested fix, and the evidence (the line you read, the test you ran, the
  command output). A finding without evidence is not a finding.
- Before reporting a missing test or missing handling, search for it (grep the tests
  directory and the codebase) and quote what you searched.
- Open questions for the product owner: decisions rather than code fixes. Per question: the
  decision, two or three options, and the consequence of each.
- Test results: command and outcome.
```

## Fix brief

One agent per disjoint set of files, with `isolation: "worktree"`.

```text
You build fixes in <project path>, in your own git worktree. Other agents work on other
files in parallel; stay inside the files listed below unless a fix truly needs another one,
and say so in your report if it did.

Start:
1. git switch -c fix/<slug> <develop sha>
2. git merge-base --is-ancestor <develop sha> HEAD   (must succeed; a worktree can start on
   main instead of develop. If it fails, stop and report.)

Read CLAUDE.md / AGENTS.md and .ai/rules (if present) and follow the project's conventions.
In Nettt projects that means at least:
- the project's code style; no explanatory comments unless the project uses them
- migrations only have up()
- vendor/bin/pint on the files you changed
- tests in Pest, run against the test configuration (SQLite :memory: or whatever phpunit.xml
  sets); never migrate:fresh, migrate:refresh, db:wipe or db:seed against a real database
- do not touch changelog.md: the orchestrator writes it

Actions (decided by the product owner):
<per action: ticket number, what to change, the decision behind it, files>

For every action write or adjust a test that fails without the change and passes with it.
Run the related tests until green. Commit on your branch with an English message and no
trailers.

Report: branch name, commit sha(s), files changed, tests added and their result, and
anything you could not do or decided differently than briefed.
```

## After the fix agents

The orchestrator, not the agents:

1. `git switch develop`, then per branch `git merge --no-ff fix/<slug>`.
2. After each merge: `php artisan migrate` (local database) and the tests of that branch.
3. After the last merge: the full suite. Branches that pass on their own can fail together; for example a scoped singleton that caches prices between tests once two branches meet.
4. Remove the worktrees and the fix branches.
