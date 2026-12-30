# Live verification

Mandatory after every release in a delivery round, also for a bugfix release. Only read-only and non-destructive commands on production. Never log in to a production CP.

Follow the section for the server from step 2 of the skill: **vm06** (Envoyer) or **vm05** (manual FTP upload).

## vm06

### 1. Envoyer finished on the release commit

Poll until the latest deployment is `finished` and its commit is the merge commit of the release on `main`. With the Nettt MCP: `envoyer-list-projects-tool` (`deployment_path: /srv/www/sites/<REMOTE_SITE_FOLDER>`) for the project id, `envoyer-get-project-tool` (`section: deployments`) for the latest deployment, `envoyer-wait-for-deployment-tool` until `has_ended`. Without the MCP in this session, the package does the same with the login of this Mac (`php artisan nettt:mcp-test` checks it, `php artisan nettt:mcp-login` logs in through the browser):

```bash
php artisan tinker --execute='
$e = app(\Nettt\NetttTools\Services\EnvoyerService::class);
$p = $e->findProjectByDeploymentPath("/srv/www/sites/".env("REMOTE_SITE_FOLDER"));
$d = $e->listDeployments((int) $p["id"])[0];
$d = $e->getDeployment((int) $p["id"], (int) $d["id"]);
echo $d["status"]." ".($d["commit_hash"] ?? "")." ".$d["commit_message"].PHP_EOL;
foreach ($d["processes"] as $x) echo $x["name"]." => ".$x["status"].PHP_EOL;'
```

Compare with `git rev-parse main`. Still running: wait a minute and check again. Failed: show the failing process to the user and stop; the round is not done.

No deployment started (push-to-deploy off): ask the user, then start one with `envoyer-start-deployment-tool`. Call it once: when the answer is unclear, look at the deployments first.

### 2. The new release is active on vm06

```bash
ssh vm06 'cd /srv/www/sites/<REMOTE_SITE_FOLDER> && readlink -f current && ls -1t releases | head -3'
```

`current` must point at the newest release directory, created by this deployment.

### 3. Migrations ran

```bash
ssh vm06 'cd /srv/www/sites/<REMOTE_SITE_FOLDER>/current && php artisan migrate:status | tail -20'
```

Every migration added in this release shows `Ran`.

### 4. One smoke test per ticket

Pick the lightest check that proves the ticket's change is live, and note command and result on the living page:

- A page or endpoint: `curl -sS -o /dev/null -w '%{http_code}\n' https://<domain>/<path>`, or `curl -sS https://<domain>/<path> | grep -c '<text that is new>'`.
- A command: run it with `--dry-run` (only when the command has that option; otherwise do not run it).
- Data or config: read-only `php artisan tinker --execute='...'` on vm06 in `current`, only selects and getters.

Anything that sends mail, writes records, calls an external API or dispatches jobs is not a smoke test. When a ticket can only be verified that way, ask the user, or list it as "na livegang controleren" in the ticket comment.

## vm05

vm05 has no Envoyer, no SSH access for this check and a firewall that blocks an IP after a burst of requests. The check is therefore read-only on **public pages only**.

### 1. The upload is done

The user confirmed in step 6 of the skill that the `deploy/` bundle is uploaded and that the paths from `deleted.txt` / `renames.txt` are removed. Without that confirmation, do not start.

### 2. One visible check per ticket

- At most **1 request per second**, and as few requests as possible: plan the URLs first, then request them one by one with a pause (`sleep 1` between `curl` calls). Never crawl, never run a link checker or a load of parallel requests against vm05.
- Per ticket, pick the public page where its result is visible and check that result itself, not only the status code: `curl -sS https://<domain>/<path> | grep -c '<text, class or asset that is new>'`. For a frontend change, check that the new build asset is referenced (the hashed file name from `public/build/manifest.json`) and loads with status 200.
- Something only visible behind a login (CP, account pages): do not log in. Ask the user to check it, or list it as "na livegang controleren" in the ticket comment.
- Forms, orders and anything that sends mail or writes records are not a check. Ask the user, or list it the same way.

Note per ticket the URL and the result on the living page.
