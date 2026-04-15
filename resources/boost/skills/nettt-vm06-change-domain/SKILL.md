---
name: nettt-vm06-change-domain
description: Change the domain of an existing project on vm06 (e.g., from test.n3ttt.nl to www.client.com). Wraps the `nettt:vm06-change-domain` Artisan command, which updates nginx, PHP-FPM, SSL, cron, and Envoyer.
---

# VM06 Change Domain

⚠️ **PRODUCTION OPERATION.** This skill invokes `php artisan nettt:vm06-change-domain` which modifies server configuration and Envoyer. The Artisan command owns all confirmations, pre-flight checks, server/Envoyer calls, and summaries.

## Required arguments

Invocation:

```
nettt-vm06-change-domain {old_domain} {new_domain}
```

- **`{old_domain}`** — current domain (e.g. `desaer.n3ttt.nl`).
- **`{new_domain}`** — new domain (e.g. `www.desaer.be`).

**If either `{old_domain}` or `{new_domain}` is missing: STOP. Do NOT run Artisan, SSH, or curl.** Show:

```
❌ Missing required argument(s).

   Usage: nettt-vm06-change-domain {old_domain} {new_domain}

   Example: nettt-vm06-change-domain desaer.n3ttt.nl www.desaer.be

   Please provide: {list missing args}
```

Only continue once both values are explicitly provided. Never infer from `.env`.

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
php artisan nettt:vm06-change-domain {old_domain} {new_domain}
```

The command runs pre-flight checks (old domain exists, new domain free, Envoyer project lookup), asks for final confirmation, then runs `change-domain.sh` on vm06 and updates Envoyer. Surface its output to the user.

For a safe preview:

```bash
php artisan nettt:vm06-change-domain {old_domain} {new_domain} --dry-run
```

## On failure

If the Artisan command exits non-zero, show its output verbatim and STOP. If the server step failed, the server may be in an inconsistent state — advise the user to log in via SSH and verify nginx/PHP-FPM config before retrying.
