---
name: nettt-launch-site
description: Launch a Nettt website on vm06 from its staging domain (*.n3ttt.nl) to the client's own domain, and run the final go-live check. First brings the project fully up to date (nettt-prepare) and proves an Envoyer release deploys cleanly, then checks DNS, cleans the content (staging links, starter demo redirects, under construction), switches the domain via nettt-vm06-change-domain (www + apex redirect + HTTPS), turns on full-page caching with every form page excluded, connects Pirsch and Oh Dear, and verifies redirects, SSL, sitemap, robots, noindex, static cache, forms, Google Translate (CORS) and old-URL redirects. Statamic sites get the full flow; Laravel sites get the domain switch and the generic checks. Use for "lanceer de site", "livegang", "go-live", "site live zetten", "launch site", "final check na livegang", or /nettt-launch-site.
license: MIT
metadata:
    author: Nettt
    tags: launch, go-live, vm06, envoyer, dns, ssl, static-caching, pirsch, seo, statamic, laravel
---

# Nettt Launch Site

**PRODUCTION OPERATION.** A launch is usually done under time pressure while the old site is already gone (DNS points to vm06 before the switch). Work in this order, keep the user posted in one short Dutch line per phase, and fix what you can directly. Never make extra backups: vm06 already has them. Talk to the user in Dutch.

## Input

- `{staging}`: current site directory on vm06, e.g. `vriendzaam.n3ttt.nl`
- `{domain}`: the client's domain, e.g. `vriendzaam.nl`. An apex domain always runs on `www.` with the apex as redirect (see `nettt-vm06-change-domain`)
- Pirsch identification code, if the user has one

Missing domain: ask. Everything else you look up.

## 1. Pre-flight: everything up to date and a deploy that works

Do this on the staging domain, before the switch, so the go-live never depends on an untested deploy.

1. Run `nettt-prepare`: git, Composer (this also brings the latest `nettt/nettt-tools` and republishes its scripts and skills), npm build and the content from the server, so the local project matches what goes live.
2. Commit via `nettt-commit` and release via `nettt-release` (develop to main). Push-to-deploy starts an Envoyer deploy; when it does not, start one with `envoyer-start-deployment-tool` of the Nettt MCP. Call it once: when the answer is unclear, look at the deployments first.
3. Wait for the deploy and check it. It must be `finished`, and every process too. With the Nettt MCP: `envoyer-list-projects-tool` (`deployment_path: /srv/www/sites/{staging}`), `envoyer-get-project-tool` (`section: deployments`) and `envoyer-wait-for-deployment-tool` until `has_ended`. Without the MCP in this session, the package does the same with the login of this Mac:

   ```bash
   php artisan tinker --execute='
   $e = app(\Nettt\NetttTools\Services\EnvoyerService::class);
   $p = $e->findProjectByDeploymentPath("/srv/www/sites/{staging}");
   $d = $e->listDeployments((int) $p["id"])[0];
   $d = $e->getDeployment((int) $p["id"], (int) $d["id"]);
   echo $d["status"]." ".$d["commit_message"].PHP_EOL;
   foreach ($d["processes"] as $x) echo $x["name"]." => ".$x["status"].PHP_EOL;'
   ```

   A failed deploy blocks the launch: show the failing process and fix it first. A deploy that fails on "nettt/nettt-tools is outdated" means the project still runs a nettt-tools version from before 2026-11-05: step 1 fixes that.
4. `php artisan nettt:mcp-test` must succeed: it shows who this Mac is logged in as at the Nettt MCP, through which the command reaches Envoyer. Not logged in: run `php artisan nettt:mcp-login`. The browser opens and the user logs in and clicks there; it is needed once per Mac and there is nothing to copy. Never ask for a key or token in the chat and never put one in a `.env`. On a Mac that is not logged in an existing `ENVOYER_API_TOKEN` in `.env` still works for now. Without any access the command stops before it changes anything.
5. DNS: `dig +short A {domain}` and `dig +short A www.{domain}`, also `@8.8.8.8` and `@1.1.1.1`. Both must return the vm06 IPv4 (`78.41.77.212`). An `AAAA` record that points elsewhere breaks the certificate request: report it and stop. Do not touch MX/SPF, those belong to whoever manages the mail.

## 2. Content scan on staging (Statamic)

The content lives in `/srv/www/sites/{staging}/shared/content`. Scan it before the switch, fix it right after (paths change during the switch).

```bash
ssh vm06 'cd /srv/www/sites/{staging}/shared/content && \
  grep -rnoE "https?://[a-z0-9.-]*(n3ttt\.nl|\.test)[^ \"\x27)<>]*" . ; \
  grep -n "under_construction\|pirsch" globals/default/advanced_settings.yaml; \
  grep -n -A10 "exclude_from_cache" globals/default/settings.yaml; \
  cat globals/default/redirects.yaml'
```

Look for:

- **Absolute links to the staging domain or a `.test` domain** in entries and globals. Replace them with a relative path (`https://{staging}/assets/x.pdf` becomes `/assets/x.pdf`), never with the new absolute domain
- **Starter demo redirects** in `globals/default/redirects.yaml` (`statamicstarter.test`, `/oude-url-2`, `/externe-url`). Remove them. Keep every real redirect from the old site
- **Old site URLs without a redirect.** Compare the old sitemap or the URLs the user has with `redirects.yaml`. Missing redirects mean lost search positions: report them
- **Pages with a form** (`grep -rln "form" collections`). Every one of them must be in `exclude_from_cache` of the `settings` global
- **Demo content** (starter news items, a demo category, an "alle blokken" page). Report it, let the user decide. Do not delete content yourself

## 3. Switch the domain

Follow `nettt-vm06-change-domain`: dry-run first, then run without prompts:

```bash
php artisan nettt:vm06-change-domain {staging} {domain} --dry-run
php artisan nettt:vm06-change-domain {staging} {domain} --force --envoyer-key=<key>
```

Ask the user for the Envoyer encryption key once if it is not the team default. The command moves the site, installs nginx with HTTPS and the apex/http redirects, requests the certificate, sets `APP_URL` on the server, rebuilds the caches of the live release, updates Envoyer and triggers a deploy. When it stops halfway, show the output and run the same command again: it resumes. When it says that it is not certain whether something was carried out, look in Envoyer first (`envoyer-get-project-tool` of the Nettt MCP, `section: deployments`, `servers` or `hooks`) and only then run it again.

## 4. Go-live settings (Statamic)

On the server, in `/srv/www/sites/www.{domain}/shared/content/globals/default/`:

| Setting | File | Value |
|---|---|---|
| `under_construction` | `advanced_settings.yaml` | `false` |
| `pirsch_identification_code` | `advanced_settings.yaml` | code of the site |
| `sitemap_taxonomies` / `sitemap_collection_taxonomies` | `advanced_settings.yaml` | only taxonomies that have a working template, otherwise `[]` |
| staging links, demo redirects | entries, `redirects.yaml` | see step 2 |

Pirsch: look the site up with the Pirsch MCP tool (`pirsch-list-websites-tool`) or use the code the user gives. No site yet: create it with `pirsch-add-website-tool` for `www.{domain}`.

Oh Dear: search with `ohdear_list_monitors` (search `{domain}` and the staging domain). An existing monitor for the old site or the staging URL gets the new URL via `ohdear_update_monitor`; never add a second monitor for the same site. No monitor yet: create one with `ohdear_create_monitor`:

- `type`: `http`, `url`: `https://www.{domain}/`, `friendly_name`: `{domain}`
- `group_name`: `Statamic` or `Laravel`, like the other monitors of that kind
- `checks`: `uptime`, `performance`, `certificate_health`, `broken_links`, `mixed_content`, `dns`, `domain`, `lighthouse`, `sitemap`

Full-page caching goes through the Envoyer environment, otherwise the next deploy reverts it. With the Nettt MCP: `envoyer-update-environment-tool` with `env_values: {"STATAMIC_STATIC_CACHING_STRATEGY": "full"}`; the first call only shows what changes, show that to the user and repeat it with the `confirmation`. Without the MCP in this session:

```bash
php artisan tinker --execute='
$e = app(\Nettt\NetttTools\Services\EnvoyerService::class);
$p = $e->findProjectByDeploymentPath("/srv/www/sites/www.{domain}");
echo $e->setEnvironmentValues((int) $p["id"], "<key>", ["STATAMIC_STATIC_CACHING_STRATEGY" => "full"], array_column($p["servers"], "id"))->name;'
```

Then apply everything on the server:

```bash
ssh vm06 'cd /srv/www/sites/www.{domain}/current && php artisan config:cache && php artisan cache:clear \
  && php please stache:refresh && php please static:clear && php please static:warm'
```

## 5. Final check

Run every check, fix what fails, and repeat until everything passes. `B=https://www.{domain}`.

| Check | How | Expected |
|---|---|---|
| Redirects | `curl -s -o /dev/null -w "%{http_code} %{redirect_url}"` on `http://{domain}`, `https://{domain}`, `http://www.{domain}` | each one `301` straight to `https://www.{domain}/` |
| SSL | `openssl s_client -connect www.{domain}:443 -servername www.{domain} \| openssl x509 -noout -enddate -ext subjectAltName` | valid, both names in the SAN |
| HSTS | `curl -sI $B/ \| grep -i strict` | present |
| Every page | every `<loc>` of `$B/sitemap.xml` | `200`, a `<title>`, no `noindex`, no `n3ttt`/`.test`/`statamicstarter` in the HTML |
| Sitemap | `$B/sitemap.xml` | only `https://www.{domain}` URLs, no 404s (taxonomy URLs!) |
| robots.txt | `curl -s -w "\n%{http_code}" $B/robots.txt` | status `200`, no `Disallow: /` |
| Static cache | `ls public/static` on the server, `curl -sI` on a page | pages present, cached pages without `set-cookie` |
| Forms | `curl -sI` on every form page, `grep _token` in the HTML | not in `public/static`, a fresh `_token` per request |
| Pirsch | `curl -s $B/ \| grep pianjs` | script with the right `data-code` |
| Google Translate | `curl -sI -H "Origin: https://example.translate.goog" $B/build/assets/<js>` and a font | `access-control-allow-origin: *` |
| Old URLs | every `url_from` in `redirects.yaml` | `301` to a page that returns `200` |
| 404 | `$B/bestaat-niet` | `404` |
| No debug output | `curl -s "$B/?page[]=1"` and `curl -s $B/bestaat-niet` | no stack trace, no `Whoops`, no file paths, no debug toolbar (`APP_DEBUG=false`) |
| No exposed files | `curl -s -o /dev/null -w "%{http_code}"` on `$B/.env`, `$B/.git/config`, `$B/storage/logs/laravel.log`, `$B/composer.json` | `404` or `403` each |
| Security headers | `curl -sI $B/` | `x-content-type-options: nosniff`, `x-frame-options` or a CSP with `frame-ancestors`, `referrer-policy`; session cookie with `secure`, `httponly`, `samesite` |
| Security round | the latest `nettt-test-development` report in `prompts/` | "Beveiliging: GO"; no report or NO-GO: run its step 9 locally before the launch. The probe itself never runs against staging or live |
| Oh Dear | `ohdear_list_monitors` with the monitor id, a few minutes after creating it | monitor on `https://www.{domain}/`, uptime and certificate green; report broken links and mixed content as findings |
| Deploy | the deploy the domain switch started, checked as in step 1.3 | `finished`, every process `finished` |

No CORS header, or robots.txt answers `404` while it shows content: the nginx config predates the cross-origin asset rule or the robots.txt fallback. Run `php artisan nettt:vm06-repair-hostnames www.{domain}` (dry-run first).

## 6. Hand-over

Report in Dutch, briefly:

- what is live and verified
- what you fixed (content links, redirects, settings)
- open points for the user: demo content, missing redirects, Search Console (add the `https://www.{domain}` property and submit the sitemap), mail/SPF at the domain manager when the site sends mail

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
