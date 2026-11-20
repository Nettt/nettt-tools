# Live verification

Mandatory after every release in a control round, also for a bugfix release. Only read-only and non-destructive commands on production.

## 1. Envoyer finished on the release commit

`ENVOYER_API_TOKEN` must be in the local `.env`. Poll until the latest deployment is `finished` and its commit is the merge commit of the release on `main`:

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

No deployment started (push-to-deploy off): ask the user, then start one with `EnvoyerService::deploy()`.

## 2. The new release is active on vm06

```bash
ssh vm06 'cd /srv/www/sites/<REMOTE_SITE_FOLDER> && readlink -f current && ls -1t releases | head -3'
```

`current` must point at the newest release directory, created by this deployment.

## 3. Migrations ran

```bash
ssh vm06 'cd /srv/www/sites/<REMOTE_SITE_FOLDER>/current && php artisan migrate:status | tail -20'
```

Every migration added in this release shows `Ran`.

## 4. One smoke test per ticket

Pick the lightest check that proves the ticket's change is live, and note command and result on the living page:

- A page or endpoint: `curl -sS -o /dev/null -w '%{http_code}\n' https://<domain>/<path>`, or `curl -sS https://<domain>/<path> | grep -c '<text that is new>'`.
- A command: run it with `--dry-run` (only when the command has that option; otherwise do not run it).
- Data or config: read-only `php artisan tinker --execute='...'` on vm06 in `current`, only selects and getters.

Anything that sends mail, writes records, calls an external API or dispatches jobs is not a smoke test. When a ticket can only be verified that way, ask the user, or list it as "na livegang controleren" in the ticket comment.
