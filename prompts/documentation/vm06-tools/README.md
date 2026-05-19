# vm06 server tools — reference mirror

The shell scripts in this folder are a **reference mirror** of the operational scripts on `vm06.nettt.nl`. They are NOT executed from this repo.

## Canonical source

`vm06:/home/nettt/*.sh` — the files that actually run when the `nettt:vm06-new-site` and `nettt:vm06-change-domain` Artisan commands `ssh` into vm06:

| Mirror file | Canonical path on vm06 | Invoked by |
|---|---|---|
| `addsite.sh` | `/home/nettt/addsite.sh` | `nettt:vm06-new-site` |
| `change-domain.sh` | `/home/nettt/change-domain.sh` | `nettt:vm06-change-domain` |
| `create-db.sh` | `/home/nettt/create-db.sh` | `nettt:vm06-new-site` |
| `removesite.sh` | `/home/nettt/removesite.sh` | (manual) |

The scripts must run on vm06 with sudo — they edit `/etc/nginx/conf.d/`, `/etc/php-fpm.d/`, `/etc/dehydrated/`, and root crontab.

## Updating

When a script changes:

1. Edit it on vm06 (`sudo nano /home/nettt/<script>.sh`), test it there.
2. Copy the new content into the matching file here and commit, so the repo reflects reality.

Do not edit the mirror and expect the server to pick it up — there is no sync.
