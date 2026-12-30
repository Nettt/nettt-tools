# Nettt Tools - AI Agent Instructions

## Project Overview

Laravel package providing deployment scripts and AI skills for Laravel and Statamic projects. Published on Packagist as `nettt/nettt-tools`.

## Architecture

```
src/
  Commands/          # Artisan commands (NetttInstallCommand, NetttStartCommand, NetttUpdateCommand)
  Http/Middleware/   # RejectPhpUploads, IgnorePartialValidationHeader (attached per request by RequestGuards)
  Enums/             # Environment, ProjectTyperoll
  Services/          # ProjectDetector, DeploymentService, SyncService, SkillsPublisher, EnvoyerService, McpClient, McpLogin, McpOAuth
  Strategies/
    Install/         # InstallStrategy interface + Statamic/Laravel implementations
    Sync/            # SyncStrategy interface + SelfHostedSyncStrategy
    Envoyer/         # EnvoyerRoute interface + McpEnvoyerRoute, DirectEnvoyerRoute (temporary)
  Support/           # RemoteConnection, SharedPaths, ErrorPayload, ComposerScripts, Vm06Hostnames, Vm06NginxConfig, NginxServerBlock, EnvFile, ReleaseStacheCache, RequestGuards, PhpUploadScanner, McpKey, McpTokens, McpHttp, Keychain, LoginLock, LoginCallbackServer, Browser, EnvoyerAccess, EnvironmentChange, EnvironmentApproval, Vm06EnvoyerSetup
  NetttToolsServiceProvider.php
tests/
  Feature/           # Command tests
  Integration/       # Tests against the real Statamic and Livewire, skipped when not installed
  Unit/              # Architecture, enum, service, and support tests
```

## Conventions

- All classes use `declare(strict_types=1)`
- All concrete classes are `final`
- Strategy pattern for install and sync operations
- Uses Laravel Prompts for CLI interactions (`info`, `warning`, `confirm`, `spin`, `select`)
- Uses `Process` facade for shell commands (never `exec()` or `shell_exec()`)
- No docblock annotations on methods with clear type hints
- Tests use Pest PHP

## External APIs

- **Envoyer** goes through the Nettt MCP, see *Envoyer through the Nettt MCP*. A new Envoyer action is a tool in the `mcp` repository first.
- **Envoyer API docs** (only for the temporary `DirectEnvoyerRoute`): <https://envoyer.io/api-documentation>. Key endpoints already used: project CRUD, server CRUD, environment GET/PUT (note: `GET /projects/{id}/environment` takes a JSON body `{"key":"..."}`), deployment hooks, deployments. Always verify the endpoint and payload shape against this URL before assuming.

## Commands

- `nettt:install` - First-time setup. Always runs `boost:install` as the final step.
- `nettt:start` - Interactive menu for local dev and production tasks. The local menu also exposes vm06 site management (new site / change domain).
- `nettt:update` - Post-update hook (triggered by `composer update`). Runs `boost:update` unless already in `post-update-cmd`.
- `nettt:pull {what=all}` - Direct, non-interactive pull of production data to local (no menu, no confirmation; stops only on errors). `what` is positional: `all` (type-appropriate default — Laravel: database + files, Statamic: content + files), `database`, `content`, or `files`. Wraps `SyncService::pullDirect()`; the interactive equivalent is the `nettt:start` → "Pull content/database from production" menu.
- `nettt:mcp-login` - Log in to the Nettt MCP with the browser, once per Mac for all projects, then test it. Needs no terminal input: only the click in the browser.
- `nettt:mcp-logout` - End the access of this Mac at the MCP and remove it from the keychain. When the MCP cannot be reached the login stays, so it can be ended later.
- `nettt:mcp-test` - Check read-only who this Mac is logged in as and whether that reaches Envoyer.
- `nettt:vm06-new-site {domain} {slug} {--alias=*} {--provider=}` - Create a new site on vm06 with Envoyer. Hostnames follow the vm06 hostname rule (see *vm06 Hostnames & nginx*). Works with GitHub and Bitbucket: the provider (`GitProvider` enum, values are the Envoyer provider keys) is detected from the `origin` remote, `--provider=github|bitbucket` overrides it, and without a recognisable remote the command asks. `EnvoyerService::createProject()` defaults to Bitbucket for backwards compatibility; the command always passes the provider explicitly. Also reachable via the `nettt:start` menu. After push-to-deploy it starts the first deployment and polls Envoyer until it is `finished` (20 min timeout); the optional content push runs only after that, never during the deployment (the deploy hook replaces `<site>/public` with a symlink, which deleted content pushed earlier). A failed or timed-out deployment stops the command without pushing. Resumable: progress is persisted to `.nettt-vm06-state.json` in the project root and the file is deleted on full success. Re-run the same command to resume after a crash. `--force-reset` discards stored state.
- `nettt:vm06-change-domain {old_domain} {new_domain} {--alias=*} {--force} {--envoyer-key=}` - Change the domain of an existing vm06 project. Hostnames follow the vm06 hostname rule; the nginx config is rebuilt from the current one. Right after the server switch it sets `APP_URL`/`REMOTE_SITE_FOLDER` in the server `.env` and rebuilds the caches of the live release, so the site works before the Envoyer deploy. `--force` skips the confirmations and `--envoyer-key` the encryption-key prompt, for non-interactive (agent) runs; such a run stops when the Envoyer environment would get another `APP_KEY` or lose keys. Also reachable via the `nettt:start` menu. Resumable via `.nettt-vm06-domain-change-state.json` (same `--force-reset` flag).
- `nettt:vm06-repair-hostnames {site?} {--all} {--alias=*} {--redirect=*} {--dry-run} {--force}` - Rebuild existing nginx configs on vm06 to the hostname rule (http → https, apex → www, aliases without www) and add the cross-origin asset locations (`Access-Control-Allow-Origin: *` on `/build/assets/`, fonts and SVGs, needed for proxies such as Google Translate) when the application block has no `Access-Control-Allow-Origin` yet, plus `try_files $uri /index.php?$query_string;` in `location = /robots.txt` / `/favicon.ico` when missing (without it the robots route answered with status 404). Keeps the https application block, regenerates http/redirect blocks, keeps the role of extra hostnames (served → alias, redirect-only → redirect) unless overridden, checks the certificate covers every name, installs via `replace-nginx-conf.sh` (backup + `nginx -t` + rollback) and verifies every hostname live afterwards.
- `nettt:vm06-publish-scripts` - Upload the five bundled vm06 site-management scripts (`addsite.sh`, `change-domain.sh`, `removesite.sh`, `create-db.sh`, `replace-nginx-conf.sh`) from `resources/vm06/` to `/home/nettt/` on vm06. SCPs over SSH as user `nettt`, then `sudo chown nettt:nettt` + `chmod 755` per file so the artisan commands (`nettt:vm06-new-site`, `nettt:vm06-change-domain`) execute the latest version. Supports `--dry-run` to preview without uploading.

## Git Workflow

- **Branches:** `main` (production) and `develop` (development)
- **Releases:** Git-flow style with `release/*` branches, `--no-ff` merges, and annotated tags
- **Tags:** No `v` prefix (e.g., `1.16.0`, not `v1.16.0`)
- **Repository:** `origin` is GitHub, `git@github.com:Nettt/nettt-tools.git` (public, because Packagist needs it). Moved from Bitbucket on 2026-11-30: since Packagist PR #1942 (2026-11-05) Packagist could no longer read the Bitbucket repository, so 1.80.0 never reached Packagist. The old `bitbucket.org/nettt/nettt-tools` stays read-only (not private, not deleted) as long as a project's `composer.lock` still points at it, because Envoyer deploys download from those URLs. Never push to it. Client projects on Bitbucket are unaffected: `GitProvider`, `EnvoyerService` and the vm06 commands keep supporting both providers.
- **Packagist:** `nettt/nettt-tools` reads from `https://github.com/Nettt/nettt-tools` and is updated by a GitHub webhook on push. After pushing a release tag, check that the version is there: `curl -s https://repo.packagist.org/p2/nettt/nettt-tools.json | grep -o '"version":"<version>"'` (can take a few minutes). Missing: check the webhook deliveries in the GitHub repo settings and the package page on Packagist before announcing the release.
- **Commits:** **Always English, never Dutch.** This applies to commit messages, branch names, PR titles and PR descriptions. Dutch is reserved for changelog entries in `changelog.md` (including example entries in skill documentation that illustrate the changelog format).

### Release announcement

After every release of this package, send one release mail without asking, directly (no draft), via the Nettt MCP (`email-send-mail-tool`) to the whole team: Cas, Kevin, Chantal and Marc. Look up their addresses with `tickets-list-employees-tool` (currently `cas@nettt.nl`, `kevin@nettt.nl`, `chantal@nettt.nl`, `marc@nettt.nl`).

- Write in Dutch, simple and clear, in the Nettt writing style (no em-dashes, no emoji, straight quotes).
- Subject: `Nettt Tools <version>: <short summary>`.
- Content: how to get the update (`composer update nettt/nettt-tools`, plus `php artisan boost:install` with Codex when a project needs Codex), what changed since the previous release (from `changelog.md`) with per change what you can do with it and why, and the full list of available skills grouped by purpose with one simple line each, marking new skills.

## Testing

```bash
./vendor/bin/pest
```

`tests/Integration` needs `statamic/cms` and `livewire/livewire`, which are not in `require-dev` because several tests assume a project without Statamic. Run these tests after changing anything in `src/Http` or `RequestGuards`: copy the repo to a temporary directory (without `vendor`), run `composer require --dev -W "orchestra/testbench:^11.0" "statamic/cms:^6.0" "livewire/livewire:^4.0"` there and then `vendor/bin/pest tests/Integration`. Repeat with testbench `^9.0` and `^10.0` (Laravel 11 and 12) and Statamic `^5.0`.

Architecture tests enforce: strict types, final classes, correct inheritance, no debugging statements.

## Key Design Decisions

- `boost:install` always runs last during `nettt:install` to ensure all packages are properly configured
- The latest-version check (`VersionChecker`) never runs in the Envoyer hooks (`nettt:start --deploy` / `--optimize`): a new nettt-tools release must not break the production deploys of projects that have not updated yet
- Request protection (`RequestGuards`) listens to `RouteMatched` and appends its middleware to `$route->computedMiddleware`, only for requests that need it. Global middleware runs before the session starts, so its validation error would be lost; a middleware group misses routes outside that group; `$route->middleware()` places it before controller middleware such as the `web` group of Livewire's upload controller
- `PhpUploadScanner` checks the raw name, the URL-decoded name and the `Str::ascii()` name, because Statamic's `AssetUploader::getSafeFilename()` does both conversions on save: `x%2Ephp.jpg` and `x.p%C2%ADhp.jpg` were stored as `x.php.jpg`
- Statamic AJAX forms get a 422 that also has Statamic's own `error` map and flat `errors` list: site scripts read `json.error` and keep "sending" forever without it
- `IgnorePartialValidationHeader` checks `isPrecognitive()`, not `isAttemptingPrecognition()`: the latter only reads a header, so a visitor could add `Precognition: true` on a route without precognition middleware and still skip rules
- `nettt:update` skips `boost:update` if it's already in the project's `post-update-cmd` (avoids double execution)
- Legacy file removal during install is comprehensive for Statamic projects; Laravel currently only removes `gitdeploy.sh` / `git-deploy.sh`
- `ComposerScripts` support class centralizes all `composer.json` script manipulation
- Deployment targets are self-hosted only (vm06) — Laravel Cloud support was removed
- Push and pull (assets + database) works for both Statamic and Laravel projects
- Database sync uses `mysqldump`/`mysql` via SSH (remote uses `sudo`, reads DB name from `.env`)
- `SelfHostedSyncStrategy` only caches a *positive* shared-layout check: `shared/` appears with the first deployment, and a cached "no" sent pushes to `<site>/public`, which that deployment replaces
- Envoyer reaches vm06 on its IPv4 address (`Vm06EnvoyerSetup::SERVER_HOST` = `78.41.77.212`), never on `vm06.nettt.nl`: the hostname has an AAAA record, Envoyer then connects over IPv6, and vm06's firewall only allows SSH over IPv4 (deploys failed with "No route to host", 2026-12-10). An existing server keeps its host; `nettt:vm06-change-domain` only points out the old hostname. New servers get PHP path `php`. Envoyer replaces the whole server on an update, so a deployment-path update keeps the current PHP path and fills an empty one with `php`; an empty PHP path often shows "connection failed". At the MCP that is the argument `php_path` of `envoyer-save-server-tool` (left out keeps the value). In Envoyer's own API `phpPath` is not documented (only `php_path` in responses)
- Push-to-deploy: the documented `PUT /projects/{id}/source` with `push_to_deploy` does the work. For GitHub the undocumented `POST /projects/{id}/deployment-hook` returns 404, so GitHub projects are verified by reading `push_to_deploy` back; Bitbucket still makes the extra call (unverified whether it is needed there)
- A Statamic site running from an Envoyer release (`.../releases/<timestamp>`) keeps its Stache in `<release>/bootstrap/cache/stache` (`ReleaseStacheCache`, applied in the service provider and baked into the config cache). The Stache caches absolute release paths under release-independent keys, so one Stache in the shared `storage/` made the live and the new release overwrite each other (`Navigation [x] not found` after activation). Never point it back at shared storage. `cache:clear` / `optimize:clear` do not reach this store, so the deploy hook runs `php please stache:clear` first, before `optimize:clear`: Composer's artisan scripts already filled it from the repository content before the shared content was linked, and the watcher ignores shared files that are older than the checkout

## Error Reporting

The package ships a self-contained error reporter that forwards uncaught exceptions
to `errors.nettt.nl`. It is wired up in consumer projects automatically; consumers
only see it through the `NETTT_ERROR_REPORTER_*` env vars (see README → *Error
Reporting*). User-facing docs live in the README; the design rationale lives here.

### Components

- `src/Services/ErrorReporter.php` — builds the sanitised payload and decides what to
  report. `report()` is the normal path (dispatches `ReportErrorJob` via
  `afterResponse()`). `reportFatalNow()` is the shutdown path (sends synchronously).
- `src/Jobs/ReportErrorJob.php` — POSTs to `ReportErrorJob::ENDPOINT` (hardcoded
  `https://errors.nettt.nl/api/errors`), 3s timeout, one transport retry, never throws.
- `src/NetttToolsServiceProvider::registerErrorReporter()` — registers the
  `reportable()` callback, the shutdown handler (`fatal_handler` flag) and the
  optional `stopIgnoring(HttpException::class)` (`report_http_exceptions` flag).
- Config: `config/nettt-tools.php` → `error_reporter.*`. `ErrorReporter` is a
  singleton, so its dedup set is per-request (PHP-FPM); fine without Octane.

### Non-obvious design decisions

- **`afterResponse()` is fragile by design and that was the original bug.** It only
  runs in `Kernel::terminate()`, which never executes when the process dies (fatal /
  OOM). That class of error was logged locally but never reached errors.nettt.nl.
  The shutdown handler (`reportFatalNow()`) exists specifically to close that gap and
  must send **synchronously** — `afterResponse()` and the queue are both unavailable
  during shutdown.
- **Only genuine fatal types are reported from shutdown** (`E_ERROR`, `E_PARSE`,
  `E_CORE_ERROR`, `E_COMPILE_ERROR`). `error_get_last()` is also non-null for ordinary
  warnings/deprecations, so anything wider would spam on nearly every request.
- **memory_limit is only ever raised, never lowered**, and only on an actual
  out-of-memory message. An earlier version bumped it unconditionally in the shutdown
  function — that *lowered* the limit on higher-memory servers and was a latent crash
  risk. Keep `raiseMemoryLimit()` upward-only.
- **`report_http_exceptions` defaults to OFF.** `stopIgnoring(HttpException::class)`
  un-ignores *all* HTTP exceptions, which makes Laravel log every 4xx (incl. 404) to
  the project log. The reporter still filters to 5xx/413, but the log-volume increase
  is the reason it is opt-in. There is no granular `stopIgnoring` for just 413/5xx.
- **Laravel runs `shouldntReport()` before `reportable()` callbacks**, so its
  `$internalDontReport` list (all `HttpException`, `ModelNotFoundException`,
  `TokenMismatchException`, `ValidationException`, …) short-circuits before the
  reporter ever sees the exception — independent of the package's own
  `IGNORED_EXCEPTIONS`.
- **The payload is plain scalars and arrays, always.** It is serialized on dispatch
  (`afterResponse()` → sync queue) and JSON-encoded on send. `Request::all()` contains
  `UploadedFile` objects, and one object anywhere made the dispatch fail with
  `Failed to serialize job` in the terminating phase, outside the reporter's
  `try/catch`: the original error was lost. `Support\ErrorPayload::sanitize()` turns
  uploaded files into `{file, size, mime, error}` and every other object, resource or
  invalid UTF-8 into a scalar. `ErrorPayload::transportable()` checks `serialize()` +
  `json_encode()` *before* dispatch; on failure it drops `input`/`log_context`, and
  then falls back to the bare error, with a `reporter_warning` in the context.
- **`logContext()` must not use `method_exists()` on the `Context` facade**: facade
  methods go through `__callStatic`, so that check was always false and the log
  context was never sent.
- **Every reporter path is fully `try/catch`-wrapped and never rethrows.** A failing
  or unreachable endpoint must never break the request or shutdown — it degrades to a
  local log line.

## Envoyer through the Nettt MCP

`EnvoyerService` is the only door to Envoyer for commands and skills. It picks one of two routes in `src/Strategies/Envoyer/`:

- `McpEnvoyerRoute`: on a Mac that is logged in. `McpClient` posts to `https://mcp.n3ttt.nl/api/v1/tools/envoyer-*-tool`; the MCP holds the only Envoyer key. Contract: `documentation/envoyer/README.md` in the `mcp` repository.
- `DirectEnvoyerRoute`: the old way with `ENVOYER_API_TOKEN`, only on a Mac that is not logged in. Temporary.

Rules:

- One login per Mac (`McpLogin`): OAuth authorization code with PKCE and a callback on `127.0.0.1` (`LoginCallbackServer`, answers with the wrong `state` are ignored). The tokens live in the macOS login keychain (service `nettt-tools-login`), go to `security -i` over stdin, and never appear in output, exceptions, process arguments or a project.
- `security -i` cuts a line off at 4096 bytes, stores the first part and runs the rest as a command. `Keychain::write()` refuses a longer value instead; the real tokens are about 1900 characters together.
- A refresh replaces both tokens and ends the old ones at once. `LoginLock` (one file in the home directory, because the temporary directory can differ per terminal) goes around read, refresh and store; the new tokens are stored before anyone uses them. After a 401 a call is repeated once with a new token, writes too: the MCP refused it before doing anything.
- A refused refresh, a second 401, a damaged item or a locked keychain is an error, not "not logged in". There is no fallback to the old token then, because a write could be carried out twice. `EnvoyerApiException::needsLogin()` marks the errors that only a new login solves.
- `EnvoyerAccess` runs at the start of the vm06 commands: it offers the login when someone can answer, and otherwise (`--force`, `--no-interaction`, no terminal) stops with the command to run, before anything on the server changes.
- `McpHttp` has its own HTTP factory and a hardcoded address: the `Http` facade of a project can carry `verify => false` or a proxy, and reports requests and answers to tools such as Telescope, tokens included.
- `NETTT_MCP_KEY` in the shell is only for a machine without a browser and goes before the login. In a project's `.env` it is ignored on purpose.
- A write is never repeated. Without a clear answer `EnvoyerApiException::unknownOutcome()` tells the user to look first. `nettt:vm06-new-site` stores the last deployment id before it starts one, so a re-run picks up a deployment whose start got no clear answer.
- An environment write takes two calls at the MCP. `EnvironmentApproval` shows the key names and warnings in between and asks; without a terminal or with `--force` it goes ahead, except for a changed `APP_KEY` or removed keys. A script that calls `EnvoyerService` without an approval callback gets the same refusal.
- Change single keys with `EnvoyerService::setEnvironmentValues()`, which reads no values. Use `updateEnvironment()` only for a complete file.
- Tests use `tests/Support/FakeMcp.php` (tools) and `FakeLogin.php` (keychain, browser, login server). `TestCase` blocks every process and request without a fake. Keep that: an unfaked login test opens the real browser and stores a real login. `McpLoginProcessesTest` refreshes from several real processes at once against `tests/Fixtures/mcp/server.php`.

### Removing the old route

When every Mac is logged in:

1. Delete `src/Strategies/Envoyer/DirectEnvoyerRoute.php` and `tests/Unit/Strategies/DirectEnvoyerRouteTest.php`.
2. In `EnvoyerService`: drop `$legacyToken`, `usesLegacyToken()`, `LEGACY_NOTICE` and the `DirectEnvoyerRoute` line in `findRoute()`. In `EnvoyerRoute` and `McpEnvoyerRoute`: drop the `$serverIds` argument of `setEnvironmentValues()`, only the old route needs it.
3. Remove the `usesLegacyToken()` notice in `EnvoyerAccess`, the token hint in `NetttMcpTestCommand`, `legacyToken` in the service provider and `envoyer.token` in `config/nettt-tools.php`.
4. Rewrite the tests that set `nettt-tools.envoyer.token` and fake `envoyer.io` (`NetttVm06NewSiteCommandTest`, `NetttVm06ChangeDomainCommandTest`, `EnvoyerServiceTest`, `McpLoginTest`, `NetttMcpLoginCommandTest`) to `FakeMcp`.
5. Keep `ENVOYER_API_TOKEN` in the `$skipPrefixes` of `buildProductionEnv()`: old `.env` files may still have it.
6. Remove the mentions in README, AGENTS.md, CLAUDE.md and the skills (`git grep ENVOYER_API_TOKEN`), and revoke the old key in Envoyer once the MCP has its own.

## vm06 Hostnames & nginx

One rule, implemented once in `src/Support/Vm06Hostnames.php` and used by new-site, change-domain and repair-hostnames:

| Input | Canonical (site, directory, `APP_URL`) | Redirects (301 → canonical) | Aliases |
|---|---|---|---|
| `craithlab.com` / `www.craithlab.com` | `www.craithlab.com` | `craithlab.com` | `--alias=store.craithlab.com` |
| `test.craithlab.com`, `x.n3ttt.nl` | unchanged | none | optional |

- An apex domain always runs on `www.`; a subdomain never gets `www.` Aliases are extra hostnames served by the same app (never apex, never `www.`).
- `src/Support/Vm06NginxConfig.php` generates the vhost: `:80` canonical + redirects → `https://<canonical>`, `:80` aliases → `https://$host`, `:443` redirect block, `:443` application block. ACME challenges (`snippets/dehydrated.conf`) and `/nginx_status` stay on plain http.
- New sites use `resources/vm06/nginx-site.conf.stub` (the former `/etc/nginx/conf.d/template` on vm06, which is no longer used). Existing configs are rebuilt with `NginxServerBlock::parseAll()`: the single https application block is kept verbatim apart from `server_name`, all other blocks are regenerated. Real vm06 configs live in `tests/Fixtures/nginx/` as regression fixtures.
- The PHP side decides hostnames and renders the config; the shell scripts only install it (uploaded to `/home/nettt/tmp/nettt-vm06/<site>.conf`). Scripts never invent hostnames or edit `server_name` with sed. `domains.txt` is edited by exact first-field match, never by regex/prefix.

## Updating vm06 Site-Management Scripts

The five shell scripts in `resources/vm06/` (`addsite.sh`, `change-domain.sh`, `removesite.sh`, `create-db.sh`, `replace-nginx-conf.sh`) are the canonical source. They are executed on `vm06.nettt.nl` under `/home/nettt/` by the artisan vm06 commands (via `sudo sh /home/nettt/<script>.sh`). The package ships them, but vm06 itself must be kept in sync manually after every release that touches these scripts.

### Workflow when editing a script

1. Edit the file in `resources/vm06/` — never in `/home/nettt/` directly on the server, otherwise the next publish run will overwrite the manual change without warning.
2. Test locally where possible (syntax: `bash -n resources/vm06/<script>.sh`).
3. Bump the package version via `/nettt-release bugfix` (or `minor` if behavior changes meaningfully). Mention the script(s) in the changelog so consumers know to re-publish.
4. From any project that has the new `nettt/nettt-tools` version installed, run:

   ```bash
   php artisan nettt:vm06-publish-scripts --dry-run   # verify what would change
   php artisan nettt:vm06-publish-scripts             # actually upload
   ```

   The command SCPs each file to `/home/nettt/`, then runs `sudo chown nettt:nettt` and `chmod 755`. SSH-as-user `nettt` requires your public key in `/home/nettt/.ssh/authorized_keys` on vm06 (port 22222) and NOPASSWD sudo for chown/chmod — both of which are already in place for any existing vm06 maintainer.

### Important notes

- `resources/vm06/` is the only source of truth. The scripts no longer live in `prompts/`.
- The publish command uses a hardcoded `vm06.nettt.nl` / port `22222` / user `nettt` — not `NETTT_REMOTE_*` — so it works regardless of the host project's remote config.
- Run the publish command after **every** package update that bumps any of the five scripts. If you forget, the artisan vm06 commands will keep executing the older version that's still on the server.

## Bundled Skills

The package ships AI skills in `resources/boost/skills/`. They are published into consumer projects (under `.ai/skills/` / boost) by `SkillsPublisher` and are invoked there with `/<skill-name>`. Each skill is a directory containing a `SKILL.md` (YAML frontmatter + instructions) plus any supporting files. Keep the directory name identical to the `name:` in the frontmatter.

Every Nettt-authored skill (`nettt-*`) ends with a `## Keeping this skill up to date` section: problems in a skill or in a tool it relies on are fixed here in `nettt-tools` (generic, because every project shares the skills), never in a project's local copy. Add the same section to new Nettt skills; `tests/Unit/Skills/BundledSkillsTest.php` enforces it.

Security is carried by four places that must stay in step: the guideline section "Security for every new feature" in `resources/boost/guidelines/core.blade.php` (lands in every project's AGENTS.md / CLAUDE.md; keep it free of Blade syntax, Boost renders the file), step 9 of `nettt-test-development` with its tools and `references/security.md` (the single source for encoding per output context), the output-encoding tracer in `nettt-code-quality-and-security`, and the review gate of `nettt-tickets-deliver`. `nettt-release` adds no second gate: the projects' own suites carry the hostile-input tests. `security-probe.mjs` has a `--self-test` and both tools are covered by `tests/Unit/Skills/SecurityToolsTest.php` (needs `node`; fixtures in `tests/Fixtures/security/`). Statamic HTML-encodes `get:`, `post:`, `old:` and `get_post` in the cascade; every other Antlers variable is raw, and HTML encoding never protects a JavaScript context. Keep the tools and the texts consistent with that.

Never ship a `*.blade.php` file inside a skill. Boost runs every `.blade.php` in a skill through `Blade::render()` and writes the output as `.md` into `.claude/skills` / `.agents/skills`. Example templates with `@vite`, `@yield`, `__()` or `request()` then render differently per environment (or to an empty file when rendering fails), so every `nettt:update` rewrites them in consumer projects. Ship Blade examples as `*.blade.php.stub`; Boost copies those verbatim. The same test enforces this.

Renaming or removing a skill: add the old name to `SkillsPublisher::RETIRED_SKILLS`. Boost treats a leftover `.ai/skills/<name>` as a user skill and keeps linking it into `.claude/skills` / `.agents/skills` forever, because `SkillsPublisher` only copies and never deletes. Every publish (`nettt:update`, `nettt:install`) therefore removes the retired names from `.ai/skills`, every agent skill folder Boost supports (symlinks are unlinked, not followed) and the `skills` list in `boost.json`. `tests/Unit/Services/SkillsPublisherTest.php` covers it and checks that no retired name is still shipped.

### Nettt-authored skills

| Skill | Purpose |
|---|---|
| `nettt-add-ticket` | Create one complete ticket (Dutch title, description, acceptance criteria, hour estimate) in the Nettt ticket system via the Nettt MCP tickets tools, after confirmation. |
| `nettt-add-todo` | Create a todo for the current project (writes into `prompts/todo/`). |
| `nettt-code-quality-and-security` | Read-only code-quality + security audit. Fans out parallel subagents, runs the full quality gate (Larastan/PHPStan, composer/npm audit, Rector dry-run, Pint, Pest) and writes one bundled Dutch report into `prompts/todo/`. XSS has its own agent that traces every visitor-data source to each output and judges the context (Antlers prints variables raw); when the site runs locally it also runs the security probe of `nettt-test-development` without `--post`. Never changes code. |
| `nettt-commit` | Commit workflow — add a changelog entry, commit all changes, push to remote. |
| `nettt-cookie-consent` | Install the Nettt cookie-consent popup (Google Consent Mode v2, per-locale legal defaults, Alpine.js, NL/DE/EN/FR) in Statamic/Laravel/static projects. |
| `nettt-documentation` | Set up, complete and maintain the client-facing CMS documentation (Statamic, Filament or Nova): docs in `documentation/`, manifest, screenshots, in-CMS viewer, changelog page and the managed agent block in CLAUDE.md and AGENTS.md. |
| `nettt-fix-errors` | Fetch live errors for the current project from the Nettt Errors MCP, plan fixes as todos, execute chosen fixes with tests, offer to commit/release. |
| `nettt-fix-writing-style` | Audit/rewrite Dutch (and Limburgs) prose to the Nettt house style and strip AI tells (em-dashes, curly quotes, emoji, AI phrasing). |
| `nettt-grill-me` | Interview the user relentlessly to harden a plan/design before building. |
| `nettt-mail` | Write a client/supplier mail in the fixed Nettt HTML layout and plain, non-technical Dutch (always via `nettt-fix-writing-style`) and save it as an Outlook draft through the Nettt MCP; never sends. Documentation mails get a personal intro, AI-written step-by-step instructions with screenshots and a closing `--- 🤖 AI gegenereerd ---` marker. Kept in sync with the copy in the Obsidian vault (`.ai/skills/nettt-mail`). |
| `nettt-php-guidelines` | Nettt-specific PHP/Laravel conventions that extend the Spatie guidelines. |
| `nettt-prepare` | Prepare a local dev environment in one go: pull code/content, update Composer, migrate, build, pull DB/content/assets from production. |
| `nettt-project-manager` | Run a project-manager session in Solo that delegates tasks to Claude Code and Codex builders in worktrees (spawned inside the current Solo project, never as new projects), tracks tasks as `nettt-add-todo` todos and keeps state and logbook in `prompts/`, reviews only risky tasks cross-harness plus a quick pre-release second opinion only for essential parts or uncertainty, leaves the full test suite to the `nettt-release` gate, merges to `develop` and prepares releases via `nettt-commit` / `nettt-release`. Never builds features itself. |
| `nettt-release` | Git-flow style release (major/minor/bugfix) with a mandatory pre-release quality gate and visible merge commits. |
| `nettt-sync-to-local` | Bring the local environment fully in sync with production (commit pending work, update + build deps, pull DB/content/files). |
| `nettt-test-development` | Quality round over a site in its local `.test` environment (not staging or live): plan van aanpak, technical crawl, design per breakpoint, WCAG 2.2 AA, screenshots, docs, SEO/GEO, a security step that attacks the site (`tools/security-probe.mjs`: marker payloads per output context confirmed in Chromium, stored input, CSRF, open redirects, exposed files, authorisation, uploads, login lockout; `tools/security-static.mjs` for patterns no page reaches; rules and worked example in `references/security.md`), plus full-page static caching switched on temporarily to prove forms and scripts work and every page with a form is in "Uitsluiten uit cache". Writes one Dutch GO/NO-GO report into `prompts/todo/` and fixes clear defects with tests. |
| `nettt-tickets-deliver` | Deliver reviewed work: take a client's open control tickets or given ticket numbers with their main tickets from the Nettt MCP, check that each passed `nettt-tickets-review` (report in `_bestanden/controle/<ticket>/rapport.md` without open decisions and with a security result, or the user's word), keep a living Artifact page updated, run a short spec gate for side effects, release, deploy (Envoyer on vm06, `nettt-vm05-gitdeploy` with a manual upload on vm05), verify live (read-only, max 1 request/s on vm05), complete the tickets with user-chosen hours and draft the client mail via `nettt-mail` from the report's "Voor de klant" section. Never reviews or fixes; sends work back to review instead. Formerly `nettt-tickets-check`. |
| `nettt-upgrade-to-laravel-13` | Phased, validated Laravel 12 → 13 upgrade with rollback. |
| `nettt-upgrade-to-statamic-6` | Phased, validated Statamic 5 → 6 upgrade with rollback. |
| `nettt-vm05-gitdeploy` | Collect all changes since the latest release into a `/deploy` directory for FTP upload. |
| `nettt-launch-site` | Launch a vm06 site from its staging domain to the client domain and run the final go-live check: DNS, content clean-up (staging links, starter redirects, under construction), domain switch via `nettt-vm06-change-domain`, full-page caching with form pages excluded, Pirsch, Oh Dear monitoring, and verification of redirects, SSL, sitemap, robots, static cache, forms, CORS and old-URL redirects. |
| `nettt-vm06-change-domain` | Change the domain of a vm06 site (go-live) via `nettt:vm06-change-domain`, following the vm06 hostname rule (www for apex, aliases never www). |
| `nettt-vm06-new-site` | Set up a new vm06 site with Envoyer via `nettt:vm06-new-site`, following the vm06 hostname rule. |
| `nettt-vm06-repair-hostnames` | Dry-run first, then repair existing vm06 nginx configs per site via `nettt:vm06-repair-hostnames`. |
| `nettt-wcag21-aa` | Install WCAG 2.1 AA accessibility techniques (contrast/font toggles, skip-link, focus styles, ARIA) on Alpine.js, plus a static contrast-checker and manual checklist. |
| `nettt-xd-to-md` | Turn an Adobe XD developer/spec link into a complete Markdown style document and archive all source assets. |

### Externally-sourced skills

These mirror upstream repositories — edit upstream, then re-sync (see *Updating Bundled Skills from Upstream*). Do not hand-edit them locally except to keep the `name:` in sync with the directory.

| Skill | Source |
|---|---|
| `agent-browser` | `vercel-labs/agent-browser` |
| `frontend-design` | `anthropics/skills` |
| `spatie-laravel-php-standards` | `spatie/boost-spatie-guidelines` |
| `nettt-grill-me` | Based on [`mattpocock/skills` — productivity/grilling](https://github.com/mattpocock/skills/blob/main/skills/productivity/grilling/SKILL.md); adapted as a Nettt skill (kept in this repo, not auto-synced). |

## Updating Bundled Skills from Upstream

Some skills in `resources/boost/skills/` are sourced from external repositories. To update them, fetch all files from the upstream repo and overwrite the local copies.

### Upstream sources

| Local skill directory | Upstream repository | Upstream path |
|---|---|---|
| `agent-browser` | `vercel-labs/agent-browser` | `resources/boost/skills/agent-browser` |
| `frontend-design` | `anthropics/skills` | `resources/boost/skills/frontend-design` |
| `spatie-laravel-php-standards` | `spatie/boost-spatie-guidelines` | `resources/boost/skills/spatie-laravel-php-standards` |

### Update procedure

```bash
# 1. List upstream files (recursively for subdirs)
gh api repos/<owner>/<repo>/contents/<path> --jq '.[].path'

# 2. Fetch each file via GitHub API
gh api repos/<owner>/<repo>/contents/<file-path> --jq '.content' | base64 -d > /tmp/upstream-file

# 3. Overwrite local files and add any new files
cp /tmp/upstream-file resources/boost/skills/<skill>/<file>

# 4. Check for removed files upstream and delete locally
# 5. Commit and release
```

### Important notes

- Keep the local skill `name` in SKILL.md frontmatter in sync with the directory name
- If upstream renames the skill, rename the local directory too and update all references (CLAUDE.md, other skills that depend on it)
- After updating, check `git diff` to review changes before committing
