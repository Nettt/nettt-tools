---
name: nettt-vm06-change-domain
description: Change the domain of an existing site on vm06 (e.g. go-live from test.craithlab.com to www.craithlab.com) with the correct hostnames, redirects and aliases. Wraps `php artisan nettt:vm06-change-domain`, which updates nginx, PHP-FPM, SSL, cron, Envoyer and APP_URL. Use for "livegang", "domein wijzigen", "site naar eigen domein".
---

# vm06: change domain

**PRODUCTION OPERATION.** `php artisan nettt:vm06-change-domain` moves the site directory and changes nginx, PHP-FPM, SSL, cron and Envoyer. Never edit nginx configs, `/etc/dehydrated/domains.txt` or `/home/nettt/` scripts by hand.

## Hostname rule (applied automatically by the command)

| New domain input | Site runs on (canonical, APP_URL, directory) | Redirects with 301 to canonical | Aliases |
|---|---|---|---|
| `craithlab.com` or `www.craithlab.com` | `www.craithlab.com` | `craithlab.com` | via `--alias` |
| `shop.example.nl` | `shop.example.nl` | none | via `--alias` |

- An apex domain **always** runs on `www.`, with the apex as a redirect. A subdomain **never** gets `www.`
- Extra hostnames for the same app go in `--alias` (never `www.`, never an apex domain).
- The new nginx config is built from the current one. Site-specific customisations in the https application block are kept; the http and redirect blocks are regenerated.
- Envoyer `APP_URL` becomes `https://<canonical>`, and the monitor and deployment path follow.

## Required input

- `{old_domain}`: the current site directory name on vm06 (e.g. `test.craithlab.com`).
- `{new_domain}`: e.g. `craithlab.com`.
- Optional aliases, only when the user names them.

If either domain is missing, stop and ask for it.

## Checks before running

1. Local environment only (`APP_ENV` not `production` or `staging`).
2. `ENVOYER_API_TOKEN` set (without it, Envoyer is skipped and the user has to update it manually).
3. DNS of **every** new hostname points to vm06. The command checks all of them and stops otherwise.

## Run

Always preview first. The dry-run shows the generated nginx config and the exact server command:

```bash
php artisan nettt:vm06-change-domain test.craithlab.com craithlab.com \
  --alias=store.craithlab.com --alias=qr.craithlab.com --dry-run
```

Then run the same command without `--dry-run`. For a run without prompts (an agent cannot answer them), add `--force --envoyer-key=<key>`; ask the user for the Envoyer encryption key when it is not the team default.

Right after the server switch the command sets `APP_URL` and `REMOTE_SITE_FOLDER` in the server `.env` and rebuilds the caches of the live release (config, routes, Stache, static cache). The site therefore works on the new domain immediately, also when the Envoyer deploy fails or takes a while.

For a complete go-live (content, full-page caching, Pirsch, final check) use `nettt-launch-site`, which calls this skill.

Afterwards, verify with curl that `http://craithlab.com`, `https://craithlab.com` and `http://www.craithlab.com` each redirect with a single 301 to `https://www.craithlab.com/`.

## On failure

Show the output verbatim and stop. The command is resumable via `.nettt-vm06-domain-change-state.json`; running it again continues where it stopped. The server script keeps nginx backups in `/home/nettt/backups/nginx/`.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
