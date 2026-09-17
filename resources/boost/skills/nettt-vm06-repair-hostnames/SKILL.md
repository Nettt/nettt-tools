---
name: nettt-vm06-repair-hostnames
description: Check and repair the nginx configs of existing sites on vm06 so http always redirects to https, an apex domain always redirects to www, and subdomains/aliases never get www. Wraps `php artisan nettt:vm06-repair-hostnames`. Use when a site is reachable without www or over http, after a release where "domain.nl without www still works", or to audit all vm06 sites.
---

# vm06: repair hostnames

**PRODUCTION OPERATION** (except with `--dry-run`). The command rebuilds `/etc/nginx/conf.d/<site>.conf` on vm06. The https application block (with all site-specific customisations) is kept, and only `server_name` changes. All http and redirect-only blocks are regenerated. Each change gets a backup in `/home/nettt/backups/nginx/`, an `nginx -t` with automatic rollback, and a live verification afterwards.

## Hostname rule

- The config file name decides the canonical host: `www.x.nl.conf` and `x.nl.conf` both mean `www.x.nl`; `test.x.nl.conf` means `test.x.nl`.
- An apex domain redirects to www. A subdomain never gets www.
- Any other hostname in the config needs a decision:
  - `--alias=<host>`: serves the same app (e.g. `store.test.craithlab.com`).
  - `--redirect=<host>`: 301 to the canonical host (e.g. an old test domain like `mecona.n3ttt.nl`).
  - Without a flag, the command asks (interactive) or skips the site (non-interactive).
- The certificate must already cover every hostname; otherwise the site is not touched.

## Workflow

1. **Always start with a dry-run** and show the summary to the user:
   ```bash
   php artisan nettt:vm06-repair-hostnames --all --dry-run
   php artisan nettt:vm06-repair-hostnames www.bestboats.nl --dry-run
   ```
2. Discuss each skipped or failed site: an unknown hostname needs a decision (ask the user), and a missing certificate name needs a dehydrated fix first.
3. Apply **per site**, not blindly with `--all`:
   ```bash
   php artisan nettt:vm06-repair-hostnames www.bestboats.nl
   php artisan nettt:vm06-repair-hostnames www.mecona.be --redirect=mecona.n3ttt.nl
   php artisan nettt:vm06-repair-hostnames test.craithlab.com --alias=store.test.craithlab.com --alias=qr.test.craithlab.com
   ```
   `--force` skips the per-site confirmation. Only use it after the user approved the dry-run diff.
4. The command verifies every hostname over http and https (exactly one 301 to the right https host). A "verification failed" result means the config **was applied**. Report what failed. Often it is DNS that doesn't point to vm06, not the config.
5. Rollback when needed: the backup path is printed per site (`sudo cp -p <backup> /etc/nginx/conf.d/<site>.conf && sudo nginx -t && sudo systemctl reload nginx`).

## Afterwards

Check that the site's `APP_URL` in Envoyer is `https://<canonical>`. Repairing nginx does not change the Laravel/Statamic environment.
