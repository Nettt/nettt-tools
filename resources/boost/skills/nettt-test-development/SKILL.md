---
name: nettt-test-development
description: Review a Nettt website in its local development environment (Herd, https://www.<project>.test) before the client sees it. Checks the build against the plan van aanpak / PvE, validates the site technically, compares it with the design at every breakpoint, audits WCAG 2.2 AA (contrast within the brand, fully clickable cards), takes screenshots of every page and block per viewport, checks the client documentation and SEO/GEO (meta, canonical, JSON-LD, sitemap, robots.txt, llms.txt), attacks the site for security holes (XSS in every output context, stored input, CSRF, open redirects, exposed files, authorisation, uploads, SQL injection), and switches full-page static caching on temporarily to prove forms and scripts still work and every page with a form is in the "Uitsluiten uit cache" setting. Writes one Dutch report with GO/NO-GO per part into prompts/todo/, then fixes the clear issues with tests. Only for local .test sites; the go-live and the check of the live site are `nettt-launch-site`. Use for "test development", "development nalopen", "check de site lokaal", "test de full page cache", "security check", "test de beveiliging", "is de site veilig", "pentest lokaal", or /nettt-test-development.
license: MIT
metadata:
    author: Nettt
    tags: qa, development, local, security, xss, static-caching, wcag, seo, design-review, statamic, laravel
---

# Nettt Test Development

A complete quality round over a website in its local development environment, in the order a client would notice problems, plus the two risks nobody notices until it is too late: security holes and bugs that only show up with full-page caching. The result is **one Dutch report** in `prompts/todo/` plus a commit with the clear fixes. Talk to the user in Dutch; code, tests and commit messages stay English.

## Scope

- **Only local `.test` sites** served by Herd (`https://www.<project>.test`). The tools refuse other hosts.
- **Not for staging (`*.n3ttt.nl`) or live sites.** Those get a separate staging/live test skill. When the user asks to check a staging or live URL with this skill, say so and stop; do not run the steps against it.

## Input

- **Local URL** (Herd: `https://www.<project>.test`; check with `herd sites` or the Boost `get-absolute-url` tool).
- **Sources**, looked up, never guessed:
  - Plan van aanpak / PvE / briefing / offerte: `prompts/documentation/`, `docs/`, the client folder in Obsidian or OneDrive if the project memory names it.
  - Design: `design/` (previews, PDF exports, XD/IDML), a design guide in `prompts/documentation/`, project memories with design rules.
  - Accepted deviations: project memories and earlier reports in `prompts/` (for instance a brand colour the client accepted below WCAG contrast). Never report an accepted deviation as new.

If the plan or the design cannot be found, ask for it before steps 2 and 4; the other steps can run without it.

## Ground rules

- **Confidentiality.** Unlaunched project names and content never go to external services (validators, PageSpeed, Rich Results Test, screenshot services) without the user's consent. Everything here runs locally.
- **Leave the environment as you found it.** Steps 9 and 10 change `.env` and local content temporarily. Back up first, restore afterwards, even when a step fails, and prove it (`cmp` on `.env`, `git status`).
- **Fix what is clearly a defect, propose what is a choice.** Broken links, missing canonical, a card that is not clickable, an empty title, a 404 in the sitemap, a form that breaks under full caching, a page with a form missing from the cache exclusions, every proven security finding: fix, with a test that fails first. Design, content and scope decisions: report as a proposal or client action.
- Follow the project's own rules (`CLAUDE.md`, `.ai/rules`): tests per feature, docs updates, changelog via `nettt-commit`. Commit and release only when asked.

## Step 1: Baseline

1. `git status` must be clean or the user knows what is pending. Note branch and last tag.
2. Run the project's full gate (`composer ci:check`, else `composer test`, else `vendor/bin/pest`). Record the result; a red baseline is finding number one.
3. `npm run build` so the local site serves current assets. Stop `npm run dev` first (a `public/hot` file makes pages load assets from the dev server).

## Step 2: Plan van aanpak versus the build

Delegate to one subagent (it reads the PDF and walks the codebase, you keep the conclusion). Ask it for a table **Eis | Bron | Status (Aanwezig / Deels / Ontbreekt / N.v.t. / Klantactie) | Bewijs** and the gaps ordered by impact. Brief it with the accepted deviations so it does not re-report them. Read-only.

## Step 3: Technical validation (crawler)

Run the crawler from the project root (it uses the project's Playwright and axe-core):

```bash
node .claude/skills/nettt-test-development/tools/crawl.mjs \
  --base=https://www.project.test --out=<scratchpad>/check \
  --consent="Alles toestaan" --ignore-https-errors \
  --accepted-colors=#ff6b6b            # only colours the client accepted
node .claude/skills/nettt-test-development/tools/summarize.mjs <scratchpad>/check/report.json
```

- URLs come from `/sitemap.xml`; add pages that are not in it (search, example block page, filtered overviews, page 2 of an overview) with `--urls=/a,/b`. A not found URL is always added.
- Per URL it records: status, console and page errors, failed requests, title/description/canonical/robots/og tags, `lang`, JSON-LD types, heading outline, images without alt or broken, cards that are not clickable as a whole, horizontal scroll per width, axe-core WCAG 2.2 AA violations. Internal links are checked once each.
- Output: `report.json`, `index.html` (contact sheet) and `screenshots/<slug>/<width>.jpg`. Keep the output in the scratchpad, not in git.

Also check, outside the crawler:
- Every URL in the sitemap answers 200 (taxonomy term pages without a template are a classic 404).
- Under construction: the project's feature tests cover the 503 for outsiders and `Disallow: /` in `robots.txt`. Do not test it by switching the shielding off.

## Step 4: Design versus site

Delegate to one subagent with the design previews, the design rules and the screenshot folder. It maps each design page to a URL, compares the screenshot at the design width (usually 1500px) and reviews 375/768/1024 for the responsive translation. Ask for "Afwijking - waar - ernst - voorstel" per page and a top 5. Placeholder copy and sample photos are not findings.

## Step 5: WCAG 2.2 AA

- Start from the crawler's axe results and the project's own accessibility tests. Contrast: fix only failures that are not an accepted brand colour; never change the house style to pass. An accepted colour needs a mitigation (high-contrast toggle) and a note in the report.
- **Cards with one link are clickable as a whole** (`references/checklist.md`, stretched link). The crawler lists every card that misses; fix each card partial, keep inline text links working above the stretched area (`relative z-10`), and add a browser test that clicks the card outside its button.
- Manual sample: keyboard only through header, menu with submenu, a form with errors, a slider, the cookie popup; focus visible and not hidden under a sticky header; text enlarged to 200%; reduced motion; high-contrast mode. Note that screen reader tests (NVDA, JAWS, VoiceOver) are manual and plan them if the PvE asks for them.

## Step 6: Screenshots

The crawler already shot every page at 375 / 768 / 1024 / 1500 / 1920. Add the states a crawler does not reach when they matter: menu and submenu open, mobile menu, cookie popup, form with errors, high contrast, large text, the page with all blocks. Point the user at `index.html` in the output folder; do not commit the screenshots.

## Step 7: Documentation

When `documentation/manifest.json` exists:
- Every manifest reference exists, every relative link in `documentation/**/*.md` and `changelog.md` resolves.
- Every block, collection, form, role and setting the client sees has a doc; nothing documented was removed.
- Screenshots are outdated when their `sources` changed after the screenshot; regenerate with `npm run docs:screenshots -- --only=...` when credentials are available (never invent a docs password).
- Fixes made in this round that the client notices get their doc update in the same commit.

## Step 8: SEO and GEO

Per page: one h1, title up to about 60 characters, a unique meta description, a self-referencing canonical (page number kept on overviews, other query strings dropped), `og:image` with a fallback, `noindex` only where intended, JSON-LD types that match the content. Site-wide: `sitemap.xml`/`sitemaps.xml` complete and 200-only, `robots.txt` served by the app with Content Signals, `llms.txt` with a summary line and every public collection, `Link: rel="describedby"` header. Duplicate descriptions caused by placeholder copy are a client action, not a code defect.

## Step 9: Security

Attack the local site the way a visitor with bad intent would. Reading the code is not enough: the hole in the worked example of `references/security.md` passed every review, because nobody had sent a hostile value. That reference holds the encoding rule per output context, how to read the results and the test that guards a fix. Read it before judging a finding.

### 9a. Static pass

```bash
node .claude/skills/nettt-test-development/tools/security-static.mjs --out=<scratchpad>/security-static.json
```

It lists the patterns a probe can miss because no crawled page reaches them: request data and variables written into JavaScript (`x-data`, `x-init`, event attributes, `<script>`), form fields that show a variable again, `| raw`, `{!! !!}`, `x-html` / `innerHTML`, raw SQL with variables, columns and redirects taken from the request, mass assignment, CSRF exemptions, uploads that keep the client's file name, state-changing GET routes.

- `high`: request data demonstrably reaches the spot. A finding.
- `review`: trace the variable to where it is set (view model, controller, tag, blueprint field). Visitor input, or editor input in a JavaScript context: a finding. Otherwise note the source and move on.

Done when every line has a verdict.

### 9b. Probe

The probe submits forms, so mail must stay local. Back up and switch, in the scratchpad:

```bash
B=<scratchpad>/security-backup && mkdir -p $B && cp .env $B/.env
```

Set `MAIL_MAILER=log` and `TYPESAFE_API_KEY=` in `.env` (the probe refuses `--post` otherwise), run `php artisan config:clear`, then from the project root:

```bash
node .claude/skills/nettt-test-development/tools/security-probe.mjs \
  --base=https://www.project.test --out=<scratchpad>/security --ignore-https-errors --post
```

- It discovers inputs itself: query parameters in links, GET and POST form fields, route segments from `php artisan route:list`, parameter names read in `resources/views`, `app/` and `routes/`, and request headers. Each gets a marker with the characters that break out of HTML text, an attribute and a JavaScript string. Every unencoded reflection is confirmed in Chromium: "script executed" is proof.
- Beyond XSS it checks: a 500 or SQL error on hostile input, open redirects, old input shown again after a failed submit, stored input on public pages, CSRF on forms and POST routes, redirect fields in forms, upload of a `.php` file, exposed files and developer tools, security headers and cookie flags, protected routes that answer without login, public API endpoints, and login lockout. `--rate-limit` also sends each form twelve times; add it when the PvE asks for throttling.
- Pages come from the sitemap, three per section (`--per-section`), because pages of one collection share a template. A second run covers what the sitemap does not hold, with a query string that puts the page in its real state: `--urls="/zoeken?q=test,/nieuws?page=2" --checks=inputs,forms`. Add `--params=` for parameter names only JavaScript knows.
- It runs as an anonymous visitor. Everything behind a login is yours in 9c.

Restore afterwards, always: `cp $B/.env .env && php artisan config:clear && cmp $B/.env .env`. Delete the test submissions (they carry the marker printed in `security.md`) after 9c.

### 9c. What the probe cannot prove

`<scratchpad>/security/security.md` ends with "Not proven by this run". Work through each line by hand as `references/security.md` describes: identifiers in URLs with a second user (IDOR), CP and admin permissions per role, the stored test submissions where staff read them, where an accepted upload landed, what a public API exposes. Without a second account or CP credentials, say so in the report instead of skipping silently; never invent a password.

### 9d. Verdict

Security is **NO-GO** while one proven finding is open: executed or unencoded XSS, SQL error, open redirect, missing CSRF, a protected route or secret file that answers, an executable upload. Findings measured only locally (stack traces with `APP_DEBUG=true`, debug toolbar, headers the production server sets) go in the report as "controleren op live", not as NO-GO. Fix in step 12; each fix starts with a test that sends the hostile value and fails.

## Step 10: Full-page cache

Live sites run Statamic's `full` static caching: nginx serves `public/static/<path>_<query>.html` without PHP, and only `{{ nocache }}` regions are fetched afterwards through `POST /!/nocache`. Locally it stays off for workability, so launch bugs hide until go-live. Forms are where it went wrong before: a form in the cached HTML carries a stale CSRF token (419) and a stale SpamGuard timer, and Statamic resolves a `redirect="#anchor"` inside a nocache region against `/!/nocache`, so the visitor lands on a 404 after sending. This step switches full caching on for the duration of the test only.

### 10a. Exclusion audit (no caching needed)

```bash
php .claude/skills/nettt-test-development/tools/cache-exclusions.php --out=<scratchpad>/exclusions.json
```

It lists every published entry with a form (form sets in a replicator or Bard, form fields), compares it with the "Uitsluiten uit cache" global (`settings.exclude_from_cache`, override with `--global=` / `--field=`) and `static_caching.exclude.urls`, and reports:
- **FORM NOT EXCLUDED**: a page with a form missing from the setting. Fix it in the CMS (or the global's yaml locally) and check why the project's listener (`UpdateCacheExclusionsOnSave` in the Nettt starter) did not add it, usually because the content was created outside the CP.
- **STALE REFERENCE**: an excluded id whose entry no longer exists. Remove it.
- **EXCLUDED, NO FORM**: excluded without a form. Ask whether that is deliberate (other dynamic content) before removing it.

Also grep the templates for forms outside the page builder (`form:create`, `{{ form:` in layouts, contact blocks in the footer). Such a form is on every page and must sit inside `{{ nocache }}`, because excluding every page is not an option. And grep for server-side randomness (`sort="random"`, `shuffle`): under full caching it freezes until the next cache clear, so it belongs in JavaScript.

### 10b. Switch full caching on, temporarily

Back up first, in the scratchpad:

```bash
B=<scratchpad>/cache-backup && mkdir -p $B
cp .env $B/.env
cp content/globals/default/advanced_settings.yaml $B/advanced_settings.yaml   # holds under_construction
```

Then change, locally only:
- `.env`: `STATAMIC_STATIC_CACHING_STRATEGY=full`; `DEBUGBAR_ENABLED=false` (otherwise the toolbar is baked into the static files); `MAIL_MAILER=log` (no real mail from test submissions); `TYPESAFE_API_KEY=` (SpamGuard then falls back to its heuristics, so a test submission costs no Jev call).
- `under_construction: false` in `advanced_settings.yaml` when it is on: the Nettt `CustomExcluder` excludes every URL while under construction is active, so nothing would be cached. This is the local file only; never touch staging or live.
- `php artisan config:clear && php artisan cache:clear && php please static:clear && php please stache:refresh`

Herd serves the static files itself (its Statamic driver checks `public/static/<path>_<query>.html`), so no nginx change is needed.

### 10c. Browser check with the cache on

```bash
node .claude/skills/nettt-test-development/tools/full-cache-check.mjs \
  --base=https://www.project.test --out=<scratchpad>/cache --exclusions=<scratchpad>/exclusions.json \
  --consent="Alles toestaan" --ignore-https-errors
node .claude/skills/nettt-test-development/tools/full-cache-check.mjs ... --urls=/page-with-form --submit=/page-with-form
```

Run it over the sitemap, then again with `--urls=` for pages outside it (example block page, `?page=2`, filter query strings, search, a tracking query string that must stay uncached). Per URL it loads the page once to write the static file and again in a fresh browser, then reports:
- an excluded page that still got a static file, and a cached page that still ran through Laravel;
- a POST form inside the static file (outside nocache), a POST form without a filled `_token`, nocache regions that were not replaced;
- console and page errors, failed requests (a failing `/!/nocache` shows the URL it was called for), Alpine not loaded, sliders not initialised.

`--submit=/path` fills the first POST form on that cached page with clearly marked test data, waits for the SpamGuard timer and sends it. It must answer without 419/500, show no errors, and leave the visitor on the same page with the success message. Submit at least one page per form type: the form in the layout or footer, a form block, and a page that is cached with a query string.

Repeat the crawler from step 3 with `--no-screenshots --no-axe` when the cached pages show script problems; the cache check covers the common ones.

### 10d. Restore, always

```bash
cp $B/.env .env && cp $B/advanced_settings.yaml content/globals/default/advanced_settings.yaml
php please static:clear && rm -rf public/static
php artisan config:clear && php artisan cache:clear && php please stache:refresh
cmp $B/.env .env && git status --short
```

Delete test submissions when the form stores them (`storage/forms/<form>/`, newer than the start of the step). `git status` may only show the fixes you made on purpose.

### 10e. Fix

Each defect gets a feature test under full caching first (the Nettt starter has `tests/Feature/StaticCachingTest.php`, which points the file cacher at a temporary path): request the page, `POST /!/nocache` with its URL, and assert on the regions it returns, for instance that the form's `_redirect` points at the page and not at `/!/nocache`.

## Step 11: Report

Write `prompts/todo/<date>_<nn>_development-check.md` (next free number) from `references/report-template.md`, in Dutch: verdict GO / NO-GO per part (security has its own row and its own section), findings with a stable ID (`TD-01`), severity, `file:line` or URL, evidence, and status (gefixt / voorstel / klantactie / bekend). Keep it scannable; long lists go in a table.

## Step 12: Fix, test, commit

1. Fix the clear defects one by one, each with a test that fails on the old code (feature test for markup and routes, browser test for clicking and JavaScript). A security fix gets the hostile-input test from `references/security.md`, and the probe is run again on that page (`--urls=`) until the finding is gone.
2. Update the client docs for anything the client notices.
3. Run the full gate; it must be green.
4. Commit through `nettt-commit` when the user asks (changelog entry only for client-visible changes). Content fixes such as the cache exclusions also have to be made in the CMS of staging or live when `content/` is not deployed by git (shared `content/` on vm06); list them and ask before touching a server.
5. Report to the user in Dutch: what was fixed, what is proposed, what waits for the client, and where the report and screenshots are. Offer a release; do not release unasked.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
