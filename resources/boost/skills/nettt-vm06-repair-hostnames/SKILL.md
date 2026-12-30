---
name: nettt-vm06-repair-hostnames
description: Check and repair the nginx configs of existing sites on vm06 so http always redirects to https, an apex domain always redirects to www, and subdomains/aliases never get www. Wraps `php artisan nettt:vm06-repair-hostnames`. Use when a site is reachable without www or over http, after a release where "domain.nl without www still works", or to audit all vm06 sites.
---

# vm06: repair hostnames

**PRODUCTION OPERATION** (except with `--dry-run`). The command rebuilds `/etc/nginx/conf.d/<site>.conf` on vm06. The https application block (with all site-specific customisations) is kept. Only `server_name` changes, plus two fixes that are added when missing: the cross-origin asset locations (for proxies such as Google Translate) and `try_files $uri /index.php?$query_string;` in the `robots.txt` and `favicon.ico` locations. All http and redirect-only blocks are regenerated. Each change gets a backup in `/home/nettt/backups/nginx/`, an `nginx -t` with automatic rollback, and a live verification afterwards.

## Hostname rule

- The config file name decides the canonical host: `www.x.nl.conf` and `x.nl.conf` both mean `www.x.nl`; `test.x.nl.conf` means `test.x.nl`.
- An apex domain redirects to www. A subdomain never gets www.
- Other hostnames in the config keep their current role. A name served by the https application block stays an **alias** (e.g. `store.test.craithlab.com`). A name that only appears in redirect blocks stays a **redirect** to the canonical host (e.g. an old test domain like `mecona.n3ttt.nl`). Override with `--alias=<host>` or `--redirect=<host>`.
- The certificate must already cover every hostname; otherwise the site is not touched.

## Workflow

1. **Always start with a dry-run** and show the summary to the user:
   ```bash
   php artisan nettt:vm06-repair-hostnames --all --dry-run
   php artisan nettt:vm06-repair-hostnames www.bestboats.nl --dry-run
   ```
2. Discuss the inferred aliases and redirects and each failed site with the user. A missing certificate name needs a dehydrated fix first.
3. Apply **per site**, not blindly with `--all`:
   ```bash
   php artisan nettt:vm06-repair-hostnames www.bestboats.nl
   php artisan nettt:vm06-repair-hostnames test.craithlab.com --redirect=qr.test.craithlab.com
   ```
   `--force` skips the per-site confirmation. Only use it after the user approved the dry-run diff.
4. The command verifies every hostname over http and https: each redirect must be exactly one 301 to the right https host. The status of a served host (e.g. 503 under construction, or an app redirect) comes from the application and is only reported. A "verification failed" result means the config **was applied** but a redirect or connection is wrong. Report it; often the cause is DNS that doesn't point to vm06.
5. Rollback when needed: the backup path is printed per site (`sudo cp -p <backup> /etc/nginx/conf.d/<site>.conf && sudo nginx -t && sudo systemctl reload nginx`).

## robots.txt returns 404

Older configs have `location = /robots.txt { access_log off; log_not_found off; }` without `try_files`. Without a `public/robots.txt` file nginx answers 404; `error_page 404 /index.php` still runs the Laravel/Statamic robots route, but the status stays 404 and crawlers ignore the file. This command adds the fallback to the application. Check a site with `curl -s -o /dev/null -w "%{http_code}" https://<site>/robots.txt` (expected `200`), and fix it with the normal workflow above (dry-run, then apply per site). The diff then only shows the `robots.txt` and `favicon.ico` lines when the hostnames are already compliant.

## Afterwards

Check that the site's `APP_URL` in Envoyer is `https://<canonical>`: `envoyer-list-projects-tool` with `deployment_path` for the project id, then `envoyer-read-environment-tool` with `keys: ["APP_URL"]` and `include_values: true` (both Nettt MCP; ask the user for the encryption key). Repairing nginx does not change the Laravel/Statamic environment.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
