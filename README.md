# Nettt Tools

Deployment scripts and AI skills for Laravel and Statamic projects.

## Requirements

- PHP 8.2+
- Laravel 12+
- Laravel Prompts 0.3+

## Installation

### Step 1: Require Package

```bash
composer require nettt/nettt-tools
```

### Step 2: Configure Site Folder

Add the required environment variable to your `.env` file:

```env
REMOTE_SITE_FOLDER=your-site-folder
```

### Step 3: Run Install Command

Always run the install command after requiring the package:

```bash
php artisan nettt:install
```

This command will:
- Offer to install [Laravel Boost](https://laravel.com/docs/12.x/boost) for AI-assisted development
- Remove legacy shell scripts (Statamic projects only)
- Publish the configuration file
- Add automatic post-update hook to composer scripts
- Run `boost:install` as the final step

### Options

```bash
# Skip confirmation prompts
php artisan nettt:install --force

# Keep backup copies of removed files
php artisan nettt:install --keep-backups
```

## Usage

### Interactive Mode

```bash
php artisan nettt:start
```

This will show a menu based on your environment:

**Local Environment:**
- Start development (update dependencies & run build)
- Pull content/database from production
- Push content/database to production
- Publish AI skills

**Production Environment:**
- Run deployment tasks
- Run optimization tasks

### Command Options

```bash
# Run development tasks directly
php artisan nettt:start --dev

# Run deployment tasks (production only)
php artisan nettt:start --deploy

# Run optimization tasks (production only)
php artisan nettt:start --optimize

# Publish AI skills to .ai/skills
php artisan nettt:start --install-skills
```

## Features

### Start Development (Local Only)

Quickly starts your development environment by running:

1. `composer update` - Updates PHP dependencies (also triggers `boost:update` via post-update hook)
2. `npm update` - Updates Node.js dependencies
3. `npm run build` - Builds frontend assets

### Pull Content (Local Only)

Syncs content from production to your local environment using SSH/rsync:

- **Statamic:** Syncs content, assets, forms, blueprints, users, and storage
- **Laravel:** Syncs storage and optionally imports the database

A backup is created before syncing.

### Push Content (Local Only)

Pushes local content to production using SSH/rsync.

- **Statamic:** Pushes shared content directories, clears remote stache and static cache
- **Laravel:** Pushes shared storage directories, optionally pushes the database

**Warning:** This is a destructive operation that overwrites production content!

- Creates a remote backup before pushing
- Requires double confirmation to proceed
- Database push requires an additional final confirmation

### Deployment (Production Only)

Handles deployment tasks based on project type:

**Statamic:**
- Links shared directories (content, assets, forms, users)
- Fixes permissions
- Ensures public symlink
- Runs `npm ci` (when the release contains `package-lock.json`, otherwise `npm install`) and `npm run build`
- Runs deployment tests
- Rebuilds the application caches and warms the Stache before Envoyer activates the release
- Keeps the Stache of every Envoyer release in `<release>/bootstrap/cache/stache` instead of the shared
  `storage/`, so warming a new release never changes the cache of the release that is still live. Skipped when
  the project sets `statamic.stache.cache_store` itself; switch off with `NETTT_PER_RELEASE_STACHE=false`

**Laravel:**
- Links shared directories (storage/app/public)
- Fixes permissions
- Runs database migrations
- Runs `npm ci` (when the release contains `package-lock.json`, otherwise `npm install`) and `npm run build`
- Runs deployment tests

### Optimization (Production Only)

Caches configuration, routes, and views. For Statamic projects with static caching enabled, it also warms the cache.

### Publish AI Skills

Publishes AI skills to your project's `.ai/skills/` directory for use with Claude Code or similar tools.

## Configuration

Add the following environment variables to your `.env` file:

```env
# Required
REMOTE_SITE_FOLDER=your-site-folder

# Optional: Remote server (defaults shown)
NETTT_REMOTE_HOST=vm06.nettt.nl
NETTT_REMOTE_USER=nettt
NETTT_REMOTE_PORT=22222
NETTT_REMOTE_BASE=/srv/www/sites

# Optional: Override auto-detection
NETTT_PROJECT_TYPE=statamic  # or 'laravel'

# Optional: Git branches (defaults shown)
NETTT_MAIN_BRANCH=main
NETTT_DEVELOP_BRANCH=develop

# Optional: error reporter (defaults shown)
NETTT_ERROR_REPORTER_ENABLED=true
NETTT_ERROR_REPORTER_LOCAL_ENABLED=false
NETTT_ERROR_REPORTER_FATAL_HANDLER=true
NETTT_ERROR_REPORTER_HTTP_EXCEPTIONS=false
```

### Access to Envoyer

The vm06 site management commands (new site, change domain) reach Envoyer through the Nettt MCP. Log in once per Mac; after that it works in every project:

```bash
php artisan nettt:mcp-login
```

Your browser opens. Log in with your Tickets account and click *Geef deze Mac toegang tot Envoyer*. There is nothing to copy: the command receives the access by itself, keeps it in the macOS keychain and renews it when needed. After 90 days without use you log in again.

- `php artisan nettt:mcp-test` shows who this Mac is logged in as and whether Envoyer can be reached.
- `php artisan nettt:mcp-logout` ends the access of this Mac.
- Not logged in yet? The vm06 commands offer the login right there. A run without prompts (`--force`, `--no-interaction`) stops with the command to run, before anything changes.
- Remove `ENVOYER_API_TOKEN` from the `.env` of your projects once you are logged in. On a Mac that is not logged in the commands still use it for now, with a notice. That route will be removed.

Only for a machine without a browser: an admin makes a key on the MCP server with `php artisan mcp:token {email} "name of the machine" --scope=envoyer --plain`, and you set it as `NETTT_MCP_KEY` in the shell of that machine. In a project's `.env` it is ignored.

Before the environment of a site in Envoyer changes, the command shows the names of the keys that are added, changed or removed and asks for approval. A run without prompts stops when `APP_KEY` would change or keys would disappear. When Envoyer gives no clear answer, nothing is repeated: look in Envoyer first, then run the command again.

`nettt:vm06-new-site` works with GitHub and Bitbucket repositories. It detects the provider from the project's `origin` remote (`github.com` or `bitbucket.org`), pre-fills the repository as `owner/name` and creates the Envoyer project on that provider; `--provider=github|bitbucket` overrides the detection. Envoyer must be connected to the provider under *Account → Source Control* and have access to the repository (for GitHub: to the organisation that owns it), otherwise creating the project or registering the push-to-deploy webhook fails.

Hostnames on vm06 follow one rule: an apex domain always runs on `www.` (`craithlab.com` → `https://www.craithlab.com`, the apex redirects with a 301), a subdomain never gets `www.` (`test.craithlab.com`, `nettt.n3ttt.nl`), and extra hostnames for the same app are passed as aliases (`--alias=store.craithlab.com`). Plain http always redirects to https. Existing sites can be checked and repaired with `php artisan nettt:vm06-repair-hostnames --all --dry-run`. The same command adds the cross-origin asset locations and the `try_files` fallback that lets the application answer `robots.txt` and `favicon.ico` (older configs answered `/robots.txt` with a 404 status).

After push-to-deploy, `nettt:vm06-new-site` starts the first deployment and waits until Envoyer reports it finished (up to 20 minutes) before it offers to push local content. A failed or unfinished deployment stops the command without pushing; re-running it starts a new deployment (after a failure) or keeps waiting (after a timeout). For GitHub projects push-to-deploy is verified by reading `push_to_deploy` back from the Envoyer project.

The vm06 commands are resumable: if a run fails partway, progress is preserved in `.nettt-vm06-state.json` (or `.nettt-vm06-domain-change-state.json` for the domain-change command) in the project root. Re-run the same command to resume from the last completed step. The state file is deleted automatically on full success and is added to `.gitignore` automatically. Pass `--force-reset` to discard stored state and start over.

## Error Reporting

The package forwards uncaught exceptions to the Nettt errors service
(`errors.nettt.nl`) so production issues are visible centrally. It is enabled by
default and **only sends in `production` and `staging`** (in `local` only when
`NETTT_ERROR_REPORTER_LOCAL_ENABLED=true`).

### How it works

- A callback is registered on Laravel's exception handler (`reportable()`); each
  reported exception is sanitised (sensitive keys redacted, only safe headers kept)
  and sent to `https://errors.nettt.nl/api/errors`.
- The callback is attached to **every** handler instance the container resolves
  (`afterResolving`), not only to the one that exists at boot. Laravel Nova rebinds
  the exception handler while serving a Nova request, so exceptions from Nova
  actions and resources are reported as well.
- For normal requests the HTTP call runs **after the response** (`afterResponse`),
  so it never delays the page.
- A **shutdown handler** additionally catches fatal, process-terminating errors
  (`E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR` — e.g. memory
  exhaustion while processing a too-large image). These die before the
  `afterResponse` phase runs, so they are sent **synchronously** from the shutdown
  handler instead. On an out-of-memory fatal the handler raises `memory_limit`
  upward (never below the server's configured value) just enough to build and send
  the report.
- The same exception within one request is sent only once (deduplication).
- Delivery is resilient: a transient connection failure is retried once, and a
  non-2xx response is logged as an error instead of silently disappearing.

### What is and isn't reported

| Reported | Not reported |
|---|---|
| Uncaught application exceptions (500s) | `ValidationException` (user input) |
| Fatal / OOM errors (via shutdown handler) | `AuthenticationException` / `AuthorizationException` |
| 5xx and 413 HTTP exceptions *(opt-in, see below)* | 404 / 405 and other 4xx HTTP exceptions |

### Safety

Every reporting path is wrapped so that a failure in the reporter can **never
break the request or the shutdown sequence** — it falls back to a local log line.
A failing or unreachable `errors.nettt.nl` does not affect the application beyond a
brief (≤3s) synchronous wait on the rare fatal-error path.

### Environment variables (defaults shown)

```dotenv
NETTT_ERROR_REPORTER_ENABLED=true          # master switch
NETTT_ERROR_REPORTER_LOCAL_ENABLED=false   # also report from local
NETTT_ERROR_REPORTER_FATAL_HANDLER=true    # shutdown handler for fatal/OOM errors
NETTT_ERROR_REPORTER_HTTP_EXCEPTIONS=false # also report 5xx + 413 (see warning)
```

> **`NETTT_ERROR_REPORTER_HTTP_EXCEPTIONS` is off by default on purpose.** Enabling
> it calls `$handler->stopIgnoring(HttpException::class)`, which removes *all*
> HTTP exceptions from Laravel's ignore list. The reporter then filters them so
> only 5xx and 413 are forwarded, **but Laravel itself will start logging every
> 4xx (including 404/405) to the project log.** Only enable this when you
> understand and accept that extra log volume.

## Request Protection

Two protections run on every site that loads the package, without configuration. The package must be in `require` (not `require-dev`), otherwise a production install with `--no-dev` leaves it out.

### Uploads with a PHP extension in the file name

Every HTTP upload is refused before it is stored when `php`, `php3`-`php8`, `phtml`, `phar`, `phps` or `pht` is a dot-separated part of the original file name, in any case: `x.php.jpg` is refused, `php-handleiding.pdf` is not. It covers frontend forms, Livewire (and therefore Filament) uploads and the control panel, including nested and multiple files. URL-encoded names such as `x%2Ephp.jpg` are refused too, because Statamic decodes them when it stores the file.

The visitor goes back to the form with a validation error, or gets a 422 for a JSON request. The message is available in Dutch and English; add another language in `lang/vendor/nettt-tools/<locale>/uploads.php`.

Switch it off for one project in a committed `config/nettt-tools.php` (there is no env variable):

```php
'uploads' => [
    'block_php_extensions' => false,
],
```

Not covered: files that never reach the application as an upload, such as direct-to-S3 uploads.

### Partial validation header

Statamic 5 validates only the fields named in a `Precognition-Validate-Only` header, also when the submission is processed normally, so a visitor could skip the validation of every other field. The package removes that header unless Laravel is really handling the request as a precognitive one. This has no switch.

## Automatic Post-Update Hook

After running `nettt:install` or `nettt:start --dev`, your project's `composer.json` will include a post-update hook that automatically runs `nettt:update` after each `composer update`.

The `nettt:update` command runs `boost:update` to keep your AI tooling in sync. It skips this if `boost:update` is already in your `post-update-cmd` scripts.

## Shared Paths Configuration

The following paths are synced/shared by default:

**Statamic (shared directory):**
- `content`
- `public/assets`
- `resources/blueprints/forms`
- `resources/forms`
- `resources/users`
- `users`

**Statamic Storage (current release):**
- `storage/form_data`
- `storage/forms`

**Laravel (shared directory):**
- `storage/app/public`

You can add additional paths in the config file under `shared.statamic_paths`, `shared.statamic_storage_paths`, and `shared.laravel_paths`.

## Project Type Detection

The package automatically detects whether your project is Laravel or Statamic by checking:

1. The `NETTT_PROJECT_TYPE` environment variable
2. The presence of `statamic/cms` in `composer.json`
3. The `Statamic\Statamic` class

## Legacy Files Removed (Statamic)

The following files are replaced by nettt-tools functionality:

| Legacy File | Replaced By |
|-------------|-------------|
| `scripts/deploy.sh` | `DeploymentService` |
| `scripts/pullcontent.sh` | `SyncService::pull()` |
| `scripts/pushcontent.sh` | `SyncService::push()` |
| `scripts/commit.sh` | Removed (no replacement) |
| `scripts/dev.sh` | `nettt:start` dev option |
| `nettt` | `php artisan nettt:start` |

## License

MIT
