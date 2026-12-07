---
name: nettt-code-quality-and-security
description: Read-only code-quality and security audit for a Nettt Laravel or Statamic project. Fans out parallel subagents (bug/security per domain + simplifier per layer + one output-encoding tracer for XSS), runs the full quality gate as a baseline (Larastan/PHPStan, composer audit, npm audit, Rector dry-run, Pint, Pest), attacks the local site with the security probe when it runs locally, and writes one bundled Dutch assessment report into prompts/todo/ with stable finding IDs and exact file:line references, so every issue is easy to locate in the codebase. This skill never changes code.
license: MIT
metadata:
    author: Nettt
    tags: security, xss, audit, code-quality, best-practices, dead-code, laravel, statamic
---

# Nettt Code Quality and Security

End-to-end **read-only audit** of a Nettt project. Works for both Laravel and Statamic (Statamic runs on Laravel, so the same checks apply plus a few Statamic-specific ones). It investigates every reasonably detectable problem - security holes, bugs and concurrency issues, best-practice violations, dead code, and simplification opportunities - and reports everything in **one bundled Dutch assessment** placed in `prompts/todo/`, so the team can find and tick off each finding straight in the codebase.

The reference output for this skill is the Sokkertantes audit pattern: a numbered, severity-ranked assessment with a quality-gate baseline, a confidence signal per finding, and a "bevestigde non-issues" section. Aim for that shape.

**Hard rule: this skill changes nothing.** No edits, no fixes, no `pint` write, no Rector apply, no Git actions. Every tool runs read-only / dry-run / test. Fixing is an explicit follow-up (offer a fix-todo or [[nettt-fix-errors]] at the end). State plainly when done that no code was touched.

## Step 1: Detect the project type and scope

1. Read `composer.json`.
   - Requires `statamic/cms` -> **Statamic**. Requires `laravel/framework` -> **Laravel**. Neither -> ask whether to continue as a generic PHP audit.
2. Note framework + PHP versions and whether Nova, Livewire, Filament, or Inertia are present - they change where to look.
3. Default scope is the application code: `app/`, `routes/`, `config/`, `database/`, `bootstrap/app.php`, `resources/views/` (Blade), and for Statamic also `*.antlers.html`, `content/`, blueprints/fieldsets, and any addons. **Never** audit `vendor/`, `node_modules/`, `storage/`, or build output.
4. Map the codebase into **domains/layers** for the fan-out in step 3 (e.g. `app/Http`, `app/Actions`, `app/Models`, `app/Filament`/Nova, payments/checkout, auth/impersonation, Blade/Antlers views). State the detected type and the domain split in one line and proceed.

## Step 2: Detect the quality profile and run the baseline (read-only)

**Not every Nettt project is built on the strict `~/Herd/laravel-starter` baseline.** Some are fully strict + `final` with a heavy test suite and a full gate (like Sokkertantes); others have tests and Pint but no strict types or static analysis (like vivixprints); others have barely any tooling (like statamicstarter). The audit must **adapt to what the project actually is** - run only what exists, and never punish a non-strict project as if it were strict.

### 2a. Determine the profile

Inspect the project and place it on a rough scale. Signals:
- `composer.json` `require-dev`: is `larastan/larastan`, `rector/rector`, `pestphp/pest-plugin-type-coverage` present?
- Config files present: `phpstan.neon(.dist)`, `rector.php`, `pint.json`.
- `composer test` script: does it exist, and does it chain type-coverage + types + lint + unit (full gate) or just lint + `artisan test`?
- Convention adoption: `% of app/ files with declare(strict_types=1)` and how many classes are `final`.
- Test depth: number of test files vs app files.

Classify as:
- **Strict** - strict_types ~100%, mostly `final`, Larastan + Rector + type-coverage gate (the laravel-starter / Sokkertantes profile).
- **Tested-but-loose** - real test suite and Pint, but no strict_types/Larastan/Rector (e.g. vivixprints).
- **Minimal** - little tooling, few tests, no gate (e.g. statamicstarter).

State the detected profile in one line.

### 2b. Run only the gates that exist

Run each tool **only if present**; never install anything. Capture output verbatim for section 1 of the report. Always the non-mutating variant.

| Tool | Run when | Command | Looks for |
| --- | --- | --- | --- |
| Combined gate | `composer test` script exists | `composer test` | Runs the project's own gate in one go |
| Larastan / PHPStan | `vendor/bin/phpstan` exists | `vendor/bin/phpstan analyse --no-progress` | Type errors, null bugs, dead branches |
| Composer audit | always | `composer audit --no-interaction --format=plain` | Known CVEs in PHP deps |
| npm audit | `package-lock.json` exists | `npm audit --omit=dev` | Known CVEs in JS deps |
| Rector | `vendor/bin/rector` exists | `vendor/bin/rector process --dry-run` | Dead code, outdated patterns |
| Pint | `vendor/bin/pint` exists | `vendor/bin/pint --test` | Style violations (report only) |
| Pest / PHPUnit | `vendor/bin/pest` or `phpunit` exists | the project's test command | Failing tests as a baseline |

Behaviour per profile:
- **Strict:** the gate is expected green. A failing gate, a missing `declare(strict_types)`, or a non-`final` class **is** a real per-finding violation - flag them individually. A green gate is itself a key finding: the *written* code meets the bar, so the real findings are mostly **missing** guards/flows the gate cannot catch.
- **Tested-but-loose / Minimal:** do **not** run tools that are not installed, and do **not** flood the report with hundreds of "mist `declare(strict_types)`" or "class niet `final`" findings. Those are not bugs here - the project simply does not follow that convention. Instead, raise this **once** as a single recommendation (see step 2c). Still run whatever *does* exist (Pint, `artisan test`, composer/npm audit) and report failures normally.

### 2c. Recommend the laravel-starter baseline (do not enforce)

For **Tested-but-loose** and **Minimal** projects, add one Low/info recommendation to the report instead of per-file nags:

> **Aanbeveling: breng dit project op de Nettt laravel-starter-standaard.** Ontbreekt nu: `<noem concreet wat mist - strict_types, final classes, Larastan, Rector, type-coverage in de gate, een volwaardig `composer test`>`. Referentie: `~/Herd/laravel-starter` (de strikte basis: strict_types overal, `final`, Larastan + Rector + Pint, en een `composer test` die type-coverage + types + lint + unit draait). Voor Statamic: `~/Herd/statamicstarter` is de huidige basis; de laravel-starter-gate is alsnog het streefbeeld voor de PHP-laag.

Keep it as advice, with effort noted. The point is to recommend the upgrade path, not to fail a project for not being there yet.

### 2d. Security tools (read-only)

Reading code misses what a request proves in a second. When the project has the `nettt-test-development` skill (`.claude/skills/nettt-test-development/tools/`, or the same path under `.agents/skills/` / `.ai/skills/`), run its two security tools and keep the output for the tracer in step 3:

```bash
node .claude/skills/nettt-test-development/tools/security-static.mjs --out=<scratchpad>/security-static.json
node .claude/skills/nettt-test-development/tools/security-probe.mjs \
  --base=https://www.project.test --out=<scratchpad>/security --ignore-https-errors
```

- The static pass always runs. It lists candidate lines; it does not judge them.
- The probe runs only when the site answers locally on its Herd `.test` URL (`herd sites`, `APP_URL`). It sends marker payloads to every input it discovers and confirms each unencoded reflection in Chromium. Run it **without `--post`**: that keeps it to GET requests, which fits this skill's read-only rule. The POST forms it lists as "not submitted" are a gap: say so in the report and name `nettt-test-development` step 9 as the follow-up.
- Site not running locally, or the skill is missing: record "probe niet gedraaid" with the reason in section 1 of the report. The XSS verdict then rests on tracing alone; say that in the summary.

If a tool errors (bad config, memory), capture it as a low-priority finding and continue - never abort the whole audit.

## Step 3: Fan-out review (parallel subagents)

This is where most findings come from. Spawn subagents in parallel, do not review serially. Two tracks:

**Bug + security track** - one agent per domain from step 1. Each agent reviews only its domain (Grep/Glob + Read), read-only, and returns a list of findings with `file:line`, a short code excerpt, severity, and a one-line impact. Cover:
- **Security:** hardcoded secrets/keys/tokens/IBANs (never reproduce the value - reference `file:line` and point to LastPass `LP: Nettt > <name>`); committed `.env*`; `APP_DEBUG`/`APP_ENV` leaks; `env()` called outside config. Injection: `whereRaw`/`selectRaw`/`DB::raw` with request data, `unserialize`/`eval`/`extract`/shell calls on input. XSS: the output-encoding tracer below owns it; domain agents hand it every place where their domain passes request or stored visitor data to a view. Mass assignment: `$request->all()` into `create/update`, missing `$fillable`/`$guarded`, assignable `role`/`is_admin`. Auth/authz: sensitive routes without `auth`/policy/`authorize()`, IDOR on guessable IDs, missing CSRF on custom POST or sensitive GET (impersonation, webhooks), missing rate-limiting on login/search, missing signed URLs. Statamic: CP/API/form endpoints without permission checks, public access to private content, debug bar on. Data exposure: resources/`toArray()` leaking hashes/tokens/PII, unvalidated uploads, path traversal, leftover `dd()`/`dump()`/`ray()`.
- **Correctness/concurrency bugs:** TOCTOU races (stock decrement, seat reservation, order-number/sequence generation), missing `lockForUpdate()`/transactions around money and webhooks, double-processing on webhook vs return-URL, status guards missing before state transitions, VAT/discount math errors, re-POST overwriting timestamps, ordering/limit bugs.

**Output-encoding tracer** - one agent, across all domains, because the source of a value and the place it is output rarely sit in the same domain. Brief it with `references/security.md` of the `nettt-test-development` skill (encoding per context, worked example) and the output of step 2d. Its task, read-only:

1. **List every source of visitor data**: `get:` / `post:` / `old:` / `get_post` and `current_full_url` / `segment_*` in Antlers; `$request`, `request()`, `old()`, route parameters and cookies in PHP; stored visitor data (form submissions, comments, profile fields, search terms, uploaded file names); and data from external APIs.
2. **Follow each source to every output**: through controllers, view models, tags, view composers, Livewire properties, API resources and mail templates, into the template line. Follow renames: `$request->input('q')` handed to the view as `query` is still the request.
3. **Judge the context of each output**, not the presence of an encoder: HTML text, quoted attribute, JavaScript string in an attribute (`x-data`, `x-init`, `@click`, `:bind`, `on*`), `<script>` block, URL attribute, HTML sink (`x-html`, `innerHTML`, `{!! !!}`, `| raw`).
4. **Apply the engine's default**: Blade `{{ }}` encodes for HTML. **Antlers outputs variables raw**; only `get:`, `post:`, `old:` and `get_post` are HTML-encoded by Statamic. HTML encoding is not enough in a JavaScript context: the browser decodes entities in an attribute before the code is evaluated.
5. **Return one row per source**: source `file:line`, every output `file:line` with its context, and the verdict safe (why) / open (which character breaks out). A probe finding on the same input makes it "bewezen in de browser"; a traced-only finding is "getraceerd, niet bewezen".

The worked example in the reference is the pattern to look for: on a Statamic search page `{{ get:q }}` inside `x-init="query = '...'"` was encoded and still exploitable, while the harmless-looking `{{ query }}` and `value="{{ hidden_q }}"` were view-model variables holding the raw request value. An audit that greps for `{!! !!}` and `| raw` finds none of the three.

Done when every source has a row, and every `high` and `review` line of the static pass is either in a row or dismissed with its source named.

**Simplifier track** - launch the **laravel-simplifier** agent per layer (`app/Http`, `app/Actions`, `app/Models`, enums, Blade/Antlers) in **report-only mode**. Explicit instruction to each:

> Analyse these files for simplification and clarity (clearer naming, Laravel-native helpers, collapsing nested conditionals, extracting duplicated logic into traits/helpers, first-party features over hand-rolled code). **Do not edit any files.** Return a plain list with `file:line`, the current pattern, the suggested simpler pattern, a one-line rationale, and an effort estimate (S/M/L).

Also flag **dead code** here (combine with Rector output): unused classes/methods/traits/imports/config keys/routes/views/components, commented-out blocks, unreachable branches, orphaned migrations/models, unused composer/npm packages.

**Confidence by overlap:** when two independent agents report the same issue, mark it "bevestigd door 2 agents" (high certainty). Let domains overlap slightly at the edges so this cross-confirmation can happen on the important paths.

For small projects a single pass is fine; scale the number of agents to the codebase size and say how many you ran.

## Step 4: Merge, de-duplicate, and score

1. Collect all agent outputs. De-duplicate; when one root cause produces many hits, state it once and list the affected files together.
2. Give each finding a **stable ID** so it can be referenced and ticked off: `S#` for security, `B#` for bugs, simplifier items grouped per layer. Keep IDs stable within the report.
3. Severity:
   - **Kritiek** - exploitable hole or data loss (exposed secret, SQL injection, auth bypass, silently broken payment flow).
   - **Hoog** - likely bug, real security weakness, or known CVE needing attention soon.
   - **Medium** - best-practice violation, N+1, dead code with risk, failing test, design smell.
   - **Low / info** - style, minor cleanup, simplification, cosmetic.
4. Keep a **bevestigde non-issues** list: things you checked and ruled out (e.g. "geld nergens als float", "search-input niet injecteerbaar"). This prevents re-litigating later.
5. Profile-aware scoring: security and correctness/concurrency findings count for **every** profile. Strictness/convention items (strict_types, `final`, static-analysis gaps) only become per-finding violations on a **Strict** project; on Tested-but-loose / Minimal they collapse into the single step 2c recommendation - do not double-report them.

## Step 5: Write one bundled audit report (Dutch)

Ensure the `prompts/` structure exists (`prompts/todo/`, `prompts/_finished/`, `prompts/documentation/`, each with `.gitkeep` - see [[nettt-add-todo]]). Write the report to:

```
prompts/todo/code-audit-YYYY-MM-DD.md
```

This is an **assessment**, not an implementation plan, so use the structure below (the Sokkertantes shape) rather than the `# Plan:` template. Write it in **Dutch** - this is the house style for audit reports, even though fix-todos and code stay English. Structure:

- **Kop + meta:** `# Code-audit <project> - DD-MM-YYYY`, then `Type: assessment-rapport (read-only). Er is niets in de code aangepast.`, `Profiel:` (Strict / Tested-but-loose / Minimal + one line why), `Scope:` (files/LOC scanned), `Lenzen:` (correctheid, security, simplifier), `Methode:` (how many parallel agents + which gates ran, and whether the security probe ran against the local site or the XSS verdict rests on tracing alone).
- **## 0. Samenvatting & oordeel** - is de code goed, in plain language; what the gate proves vs what it cannot catch; then a **Topprioriteiten**-table (fix voor livegang) with columns: `#` (ID), `Bevinding`, `Type`, `Bevestigd door`.
- **## 1. Baseline quality gate** - the literal results from step 2 (groen/rood per tool), including the static security pass and the probe (pages and inputs attacked, findings, POST forms not submitted).
- **## 2. Security-bevindingen** - grouped `### KRITIEK / HOOG`, `### MEDIUM`, `### LOW / INFO`, each finding `**S# - titel** (severity, bevestigd door N agents)` + `file:line` + short excerpt + impact + recommended fix (description only). Include the tracer's table **Invoer | Bron | Uitvoer (context) | Oordeel | Bewijs (browser / getraceerd)** for every visitor-data source. End with `**Bevestigde non-issues:**`.
- **## 3. Correctheids-/concurrency-bugs** - same shape with `B#` IDs.
- **## 4. Simplifier-voorstellen** - grouped per layer (Actions, Support/Services, Controllers/Livewire/Filament, Models/Enums, Blade-views), each item with `file:line`, the simplification, and effort `(S/M/L)`. Note that nothing was applied.
- **## 5. Aanbevolen volgorde van werken** - numbered: first the Kritiek/Hoog set to fix before go-live, then medium, then low + simplifier. For Tested-but-loose / Minimal projects, include the step 2c laravel-starter-standaard recommendation here as a separate "kwaliteitslat verhogen"-item (advice, not a blocker). End with the offer to generate a follow-up fix-todo.

Every finding carries an exact `path/to/file.php:line` - that is what makes it findable in the codebase. Never copy a secret's value into the report.

## Step 6: Report back

Print a short summary to the user:
- Project type, scope, how many agents ran, and the gate result (groen/rood).
- Severity counts and the top 3-5 findings (Kritiek/Hoog first), each with ID + `file:line`.
- Which tools ran and which were absent.
- The path to the written report (`prompts/todo/code-audit-YYYY-MM-DD.md`).
- A clear reminder that **no code was changed**, and offer the follow-up: generate a fix-todo in `# Plan:` form ([[nettt-add-todo]]) that implements only the Kritiek/Hoog findings with a regression test per fix (for a security fix: a test that sends the hostile value, as in `references/security.md` of `nettt-test-development`), or run [[nettt-fix-errors]]. Do not start fixing without explicit go-ahead.

## Important notes

- Read-only, always. If tempted to "just fix this one thing", stop - that is a separate, user-approved step.
- Never run Git actions; the project sync handles Git automatically (see the project CLAUDE.md).
- Never invent findings or CVEs. Report only what you actually saw in the code or what a tool actually returned. If unsure whether something is exploitable, say so in the finding rather than overstating it.
- Do not reproduce secret values; reference `file:line` and the type, and point to LastPass.
- Report content is Dutch; code, finding fixes handed to implementers, and any follow-up fix-todo are English. Respect the standards: spatie-laravel-php-standards as the base, nettt-php-guidelines on top.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
