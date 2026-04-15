---
name: nettt-vm06-new-site
description: Full setup of a new project on vm06 with Envoyer. Wraps the `nettt:vm06-new-site` Artisan command, which creates the site on the server, configures Envoyer, and starts the first deployment.
---

# VM06 New Site Setup

⚠️ **PRODUCTION OPERATION.** This skill invokes `php artisan nettt:vm06-new-site` which makes changes to vm06 and Envoyer. The Artisan command owns all confirmations, pre-flight checks, server/Envoyer calls, and summaries.

## Required arguments

Invocation:

```
nettt-vm06-new-site {domain} {slug}
```

- **`{domain}`** — full domain (e.g. `www.nettt.nl` or `nettt.n3ttt.nl`). The domain is NOT derived from the slug.
- **`{slug}`** — project slug, lowercase letters/numbers/hyphens only (e.g. `nettt`).

**If either `{domain}` or `{slug}` is missing: STOP. Do NOT run Artisan, SSH, or curl.** Show:

```
❌ Missing required argument(s).

   Usage: nettt-vm06-new-site {domain} {slug}

   Examples:
     nettt-vm06-new-site www.nettt.nl nettt
     nettt-vm06-new-site nettt.n3ttt.nl nettt

   Please provide: {list missing args}
```

Only continue once both values are explicitly provided. Never guess, never fall back to `{slug}.n3ttt.nl`.

## Environment gate

Before invoking Artisan, validate:

1. **Must be LOCAL.** `grep '^APP_ENV=' .env` — if `production` or `staging`, STOP:
   ```
   ❌ BLOCKED: This skill may only be run from a LOCAL environment.
   ```

2. **Token must be set.** `grep '^ENVOYER_API_TOKEN=' .env` — if missing/empty, STOP:
   ```
   ❌ BLOCKED: ENVOYER_API_TOKEN is missing from your .env.
      Create one at https://envoyer.io/user/api and add:
      ENVOYER_API_TOKEN=your-token-here
   ```

## Run the command

```bash
php artisan nettt:vm06-new-site {domain} {slug}
```

Let the command drive the flow: it prompts for repository, branch, project type, PHP version, database creation, and runs pre-flight checks + server/Envoyer setup. Surface its output to the user.

For a safe preview, the user can add `--dry-run`:

```bash
php artisan nettt:vm06-new-site {domain} {slug} --dry-run
```

## On failure

If the Artisan command exits non-zero, show its output verbatim and STOP. The command prints which steps already completed — do not re-run without reading that list.
