---
name: nettt-vm06-new-site
description: Set up a new Laravel or Statamic site on vm06 with Envoyer, with the correct hostnames (apex domain always runs on www with a redirect, subdomains never get www, extra hostnames as aliases). Wraps `php artisan nettt:vm06-new-site`. Use when the user wants to put a new site on vm06, create a site/test environment, or asks for "nieuwe site op vm06".
---

# vm06: new site

**PRODUCTION OPERATION.** `php artisan nettt:vm06-new-site` changes vm06 (nginx, PHP-FPM, SSL, cron, database) and Envoyer. The Artisan command owns all confirmations, checks and server calls. Never create or edit nginx configs, `/etc/dehydrated/domains.txt` or the scripts in `/home/nettt/` by hand.

## Hostname rule (applied automatically by the command)

| Input | Site runs on (canonical, APP_URL, directory) | Redirects with 301 to canonical | Aliases |
|---|---|---|---|
| `craithlab.com` or `www.craithlab.com` | `www.craithlab.com` | `craithlab.com` | via `--alias` |
| `test.craithlab.com` | `test.craithlab.com` | none | via `--alias` |
| `nettt.n3ttt.nl` | `nettt.n3ttt.nl` | none | none |

- An apex domain **always** runs on `www.` The bare apex only redirects. Never `craithlab.com` as the site itself.
- A subdomain **never** gets `www.` (`store.craithlab.com`, `qr.craithlab.com`, `*.n3ttt.nl`).
- Aliases are extra hostnames served by the same app, in the same vhost, with the same certificate, e.g. `--alias=store.craithlab.com --alias=qr.craithlab.com`. An alias can't be an apex domain and can't start with `www.`
- http always redirects to https. ACME challenges stay reachable over http.
- `APP_URL` becomes `https://<canonical>` and `REMOTE_SITE_FOLDER` becomes `<canonical>`.

## Required input

- `{domain}`: e.g. `craithlab.com`, `www.nettt.nl` or `nettt.n3ttt.nl`. Never guess it from the slug.
- `{slug}`: lowercase letters, numbers, hyphens (e.g. `craithlab`).
- Optional aliases: only when the user names them.

If `{domain}` or `{slug}` is missing, stop and ask for it. Don't run Artisan, SSH or curl.

## Checks before running

1. Local environment only: `grep '^APP_ENV=' .env` must not be `production` or `staging`.
2. `php artisan nettt:mcp-test` must succeed: it shows who this Mac is logged in as at the Nettt MCP, through which the command reaches Envoyer. Not logged in: run `php artisan nettt:mcp-login`. The browser opens and the user logs in and clicks there; it is needed once per Mac and there is nothing to copy. Never ask for a key or token in the chat and never put one in a `.env`. On a Mac that is not logged in an existing `ENVOYER_API_TOKEN` in `.env` still works for now.
3. DNS: **every** hostname (canonical, the apex redirect and all aliases) must point to vm06. The command checks this and stops if one does not.
4. Repository: `git remote get-url origin` tells the git provider. GitHub (`github.com`) and Bitbucket (`bitbucket.org`, `ssh.bitbucket.org`) both work. Envoyer must be connected to that provider (Envoyer > Account > Source Control) with access to the repository; for GitHub that includes access to the `Nettt` organisation.

## Git provider

The command detects the provider from the `origin` remote and asks for the repository with the matching label (`GitHub repository` / `Bitbucket repository`), pre-filled as `owner/name` from the remote. Without a recognisable remote it asks for the provider first (default GitHub) and suggests `Nettt/{slug}` on GitHub or `nettt/{slug}` on Bitbucket. Override the detection with `--provider=github` or `--provider=bitbucket`, for example when the remote still points to the old Bitbucket repository but the site must deploy from GitHub. Push-to-deploy uses the provider of the Envoyer project, so it works the same for both. For a GitHub project the command checks that `push_to_deploy` is on by reading the project back from Envoyer.

## Run

Always preview first. The dry-run prints the resolved hostnames and the complete generated nginx config:

```bash
php artisan nettt:vm06-new-site {domain} {slug} --dry-run
php artisan nettt:vm06-new-site craithlab.com craithlab --alias=store.craithlab.com --alias=qr.craithlab.com --dry-run
```

Show the hostname overview to the user, then run the same command without `--dry-run`. The command asks for the repository (and the provider when the remote does not tell), branch, project type, database and Envoyer encryption key. Before the environment in Envoyer changes, the command shows the names of the keys that are added, changed or removed, with any warning. The user approves that; do not approve a change of `APP_KEY` or removed keys for them.

## First deployment and content push

After push-to-deploy the command starts the first deployment and **waits until Envoyer reports it finished** (it polls every 10 seconds and prints the status, for at most 20 minutes). Only then does it ask whether to push local content: for Statamic the assets (`public/assets`, into `shared/public/assets`), for Laravel the database and `storage/app/public`. Never push content yourself (`nettt:start`, rsync) while the first deployment is still running: the deploy hook replaces `<site>/public` with a symlink to `current/public`, so files pushed before that are deleted.

- **Deployment failed:** the push is skipped and the command stops. Check the deployment log in Envoyer, fix the cause, and run the same command again. It starts a new deployment and pushes after that one has finished.
- **Deployment still running after 20 minutes:** the command stops. Running it again keeps waiting for the same deployment.
- **`shared/` (Statamic) or `current/` missing after a finished deployment:** the push is skipped, because the deploy hook did not link the shared paths. Check the "Bash deploy" hook output in Envoyer.

## On failure

Show the output verbatim and stop. The command is resumable: its progress lives in `.nettt-vm06-state.json`, so running the same command again continues where it stopped. When it says that it is not certain whether something was carried out, look in Envoyer first (`envoyer-get-project-tool` of the Nettt MCP, `section: deployments`, `servers` or `hooks`) and only then run it again. Don't delete that file unless the user asks (`--force-reset`).

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
