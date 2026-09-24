# Plan: hostnames op vm06 altijd correct (www-redirect, https, aliassen)

## Context

Bij de release van www.nettt.nl bleek `https://nettt.nl` (en `http://`) gewoon 200 te geven in plaats van door te sturen naar `https://www.nettt.nl`. De oorzaak zit in de vm06-provisioning van nettt-tools en de server-template:

- `/etc/nginx/conf.d/template` staat alleen op vm06 (niet in git). Die heeft één server-blok per poort, met `#return 301 https://$server_name$request_uri;` uitgecommentarieerd.
- `resources/vm06/addsite.sh:22-31` zet `www.x x` samen in één `server_name`, dus beide namen serveren de site.
- `resources/vm06/change-domain.sh:37-57` doet hetzelfde, en zet bij subdomeinen zelfs `www.` ervoor (`www.store.craithlab.com`).
- `change-domain.sh:103` (`sed "s|server_name .*;|…|g"`) overschrijft élke `server_name`. Een handmatige redirect-fix sneuvelt dus bij een volgende domeinwissel.
- Er is geen hostname-logica in PHP. `APP_URL`, `REMOTE_SITE_FOLDER`, de deployment-map en de Envoyer-monitor gebruiken het domein letterlijk zoals ingetypt (`NetttVm06NewSiteCommand.php:116, 452, 649-650`; `NetttVm06ChangeDomainCommand.php:398, 436-437`).
- De skills `nettt-vm06-new-site` en `nettt-vm06-change-domain` zijn verwijderd (changelog 2026-05-01), maar verouderde kopieën staan nog in projecten (bv. `~/Herd/nettt/.ai/skills/`).

**Al gedaan (handmatig, 2026-09-17):** `/etc/nginx/conf.d/www.nettt.nl.conf` is omgebouwd naar het doelpatroon hieronder (backup `www.nettt.nl.conf.bak-20260917-*`). Nu werkt: `http(s)://nettt.nl` en `http://www.nettt.nl` → 301 `https://www.nettt.nl`.

**Audit live-sites (curl, 2026-09-17), nog fout:**

| Site | Probleem |
|---|---|
| ambulancezorglimburg.nl | apex (http en https) geeft 200, geen redirect |
| vsvnoordlimburg.nl | apex (http en https) geeft 200, geen redirect |
| groenekruisleden.nl | https-apex 200; `http://groenekruisleden.nl` stuurt door naar `groenekruis.n3ttt.nl` (verkeerd) |
| vivixprints.com, bestboats.nl, sokkertantes.com | `http://www.` geeft 200 (geen https) |
| weareroermond.com, kleingelukuitroerdalen.nl | `http://www.` → `https://apex` → `https://www.`: dubbele hop |

**Doel:** één vastgelegde regel, versiebeheerd en getest in nettt-tools. Die regel levert bij nieuwe sites, domeinwissels én bestaande sites altijd dezelfde nginx-config op, voor Statamic- en Laravel-projecten.

## De hostname-regel

| Invoer | Canonical (site, map, APP_URL) | Redirect → canonical | Aliassen (zelfde app, nooit www) |
|---|---|---|---|
| `craithlab.com` of `www.craithlab.com` | `www.craithlab.com` | `craithlab.com` | `--alias=store.craithlab.com --alias=qr.craithlab.com` |
| `test.craithlab.com` | `test.craithlab.com` | geen | `--alias=store.test.craithlab.com` |
| `nettt.n3ttt.nl` | `nettt.n3ttt.nl` | geen | geen |

- **Apex:** 2 labels, of 3 labels bij een korte lijst multi-label suffixes (`co.uk`, `org.uk`, `com.au`, `co.nz`). Apex en `www.apex` → canonical `www.apex`, apex wordt redirect.
- **Subdomeinen** krijgen nooit een www-variant en nooit een redirect.
- **Aliassen** (zoals store./qr. bij craithlab) serveren dezelfde app in dezelfde vhost, met hetzelfde certificaat. Een alias mag geen apex zijn en niet met `www.` beginnen; anders volgt een validatiefout.
- **Normalisatie:** lowercase; `http(s)://`, pad, poort en trailing dot of slash weghalen.

## Changes

### 1. `src/Support/Vm06Hostnames.php` (nieuw)

Final readonly value object, de enige plek waar de regel leeft.

```php
final readonly class Vm06Hostnames
{
    /** @param list<string> $redirectHosts @param list<string> $aliases */
    private function __construct(
        public string $canonical,
        public array $redirectHosts,
        public array $aliases,
    ) {}

    /** @param list<string> $aliases */
    public static function fromInput(string $domain, array $aliases = []): self { /* normaliseren + regel */ }

    /** Canonical eerst: dehydrated maakt certs/<canonical>/ aan. @return list<string> */
    public function certificateNames(): array
    {
        return [$this->canonical, ...$this->redirectHosts, ...$this->aliases];
    }

    public function siteDirectory(): string { return $this->canonical; }

    public function appUrl(): string { return "https://{$this->canonical}"; }
}
```

Gooit een `InvalidArgumentException`, of een bestaande exception uit `src/Exceptions`, bij een ongeldige hostnaam of alias.

### 2. `resources/vm06/nginx-site.conf.stub` (nieuw) + `src/Support/Vm06NginxConfig.php` (nieuw)

- Haal `/etc/nginx/conf.d/template` van vm06 op en zet die als stub in git. Alleen het `:443`-hoofdblok blijft over, dus met static-cache `try_files`, quic/http2, Alt-Svc, headers, `nginx_status` en php-fpm-socket `_KLANT_`.
- `Vm06NginxConfig::render(Vm06Hostnames $hostnames): string` bouwt de volledige config. Patroon (zoals nu live op www.nettt.nl.conf):

```nginx
# 1. HTTP voor canonical + redirects → https://canonical (ACME blijft direct bereikbaar)
server {
    listen 78.41.77.212:80;
    listen [2001:4038:0:119::7]:80;
    server_name www.craithlab.com craithlab.com;

    include snippets/dehydrated.conf;

    location / {
        return 301 https://www.craithlab.com$request_uri;
    }

    location /nginx_status { stub_status on; access_log off; allow 83.137.20.113; allow 83.137.20.114; allow 2001:4038:0:20::113; deny all; }
}

# 2. HTTP voor aliassen → https met behoud van host (alleen als er aliassen zijn)
server {
    listen 78.41.77.212:80;
    listen [2001:4038:0:119::7]:80;
    server_name store.craithlab.com qr.craithlab.com;

    include snippets/dehydrated.conf;

    location / {
        return 301 https://$host$request_uri;
    }
}

# 3. HTTPS apex → www (alleen bij apex)
server {
    listen 78.41.77.212:443 ssl;
    listen [2001:4038:0:119::7]:443 ssl;
    http2 on;
    server_name craithlab.com;

    ssl_certificate /etc/dehydrated/certs/www.craithlab.com/fullchain.pem;
    ssl_certificate_key /etc/dehydrated/certs/www.craithlab.com/privkey.pem;
    include snippets/hsts.conf;
    include snippets/ssl.conf;
    include snippets/dehydrated.conf;

    location / {
        return 301 https://www.craithlab.com$request_uri;
    }
}

# 4. HTTPS hoofdblok (stub): server_name canonical + aliassen
server {
    listen 78.41.77.212:443 quic;
    listen 78.41.77.212:443 ssl;
    ...
    server_name www.craithlab.com store.craithlab.com qr.craithlab.com;
    ...
}
```

Let op: `ssl_certificate` en `root` gebruiken altijd de canonical. De IP's en `nginx_status`-allows komen uit `config/nettt-tools.php` (nieuwe `vm06.nginx`-sectie), niet hardcoded in PHP.

### 3. `src/Commands/NetttVm06NewSiteCommand.php`

- Signature krijgt `{--alias=* : Extra hostnames voor dezelfde app (nooit www), bv. store.craithlab.com}`.
- Direct na het inlezen: `$hostnames = Vm06Hostnames::fromInput($domain, $this->option('alias'))`. Toon een tabel met canonical, redirects en aliassen, en laat die bevestigen (`confirm`).
- Vervang overal de ruwe `$domain` door `$hostnames->canonical` of `->appUrl()`: `deploymentPath` (116), Envoyer-monitor (452), `APP_URL`/`REMOTE_SITE_FOLDER` (649-650, 717-718), lokale `.env` (175), samenvatting (804), `Vm06SiteState::load` (74).
- Vóór `addsite.sh`: `Vm06NginxConfig::render()` naar een tempfile, dan `RemoteConnection::scpToRemote()` naar `/tmp/nettt-vm06/<canonical>.conf`.
- Remote aanroep wordt `sudo sh /home/nettt/addsite.sh <canonical> <slug> <cert-namen…>`, elk argument met `escapeshellarg`.

### 4. `src/Commands/NetttVm06ChangeDomainCommand.php`

- Zelfde `--alias=*` en `Vm06Hostnames` voor het nieuwe domein. Het oude domein wordt alleen genormaliseerd.
- `checkDnsPointsToServer` (225-273) controleert álle `certificateNames()`, niet alleen `new_domain`.
- Config renderen en uploaden (zoals bij new-site), daarna `sudo sh /home/nettt/change-domain.sh <old> <canonical> <cert-namen…>`.
- Envoyer-monitor en env (398, 436-437) krijgen `->appUrl()` en `->canonical`.

### 5. Gedeelde helpers

- De identieke `remoteDirectoryExists()` (NewSite 341, ChangeDomain 275) wordt één methode op `RemoteConnection`.
- `updateLocalEnvFile()` staat in beide commando's met ander gedrag. Maak er één helper van (bv. `src/Support/EnvFile.php`) die een ontbrekende key toevoegt.

### 6. `src/Commands/NetttStartCommand.php:124-163`

- Voorbeeldteksten: `craithlab.com (wordt www.craithlab.com)`, `test.craithlab.com`.
- Extra `text()`-prompt "Extra hostnames (komma-gescheiden, optioneel)", doorgeven als `--alias`.

### 7. Shell-scripts `resources/vm06/`

**`addsite.sh <canonical> <slug> <cert-namen…>`**
- Guards `${1:-}` en `${2:-}`, en minimaal één certificaatnaam.
- `install -m 644 /tmp/nettt-vm06/$CANONICAL.conf /etc/nginx/conf.d/$CANONICAL.conf`, daarna `sed -i "s/_KLANT_/$KLANT/g"`. Geen `cp template` en geen `server_name`-sed meer.
- DNS-check in een lus over alle certificaatnamen.
- `domains.txt`: regel = namen met spaties; alleen toevoegen als het eerste veld nog niet bestaat (`awk '$1 == c'`), niet via substring-`grep -qF`.
- `dehydrated -c --domain "<regel>"`, daarna `nginx -t` en reload; tempfile opruimen.

**`change-domain.sh <old> <new-canonical> <cert-namen…>`**
- Guards `${1:-}`/`${2:-}` (nu faalt `set -u` zonder usage).
- `build_server_name`/`build_dehydrated_entry` en de `server_name`-sed (103) verdwijnen.
- Backup van de oude conf naar `/home/nettt/backups/nginx/<old>.conf.bak-<ts>`, daarna de geüploade conf installeren en `_KLANT_` vervangen. De pool-naam haal je uit de oude conf (`fastcgi_pass unix:/run/php-fpm/<pool>.sock`).
- `domains.txt`: oude regel verwijderen waar het eerste veld `old` of `www.old` is (`awk`, exact, geen regex); nieuwe regel toevoegen.
- Volgorde: certificaat, `nginx -t` (bij fout: backup terugzetten en `exit 1`), `php-fpm -t`, reload.

**`removesite.sh`**
- `sed -i "/^$DOMEIN/d"` (75) vervangen door een exacte `awk`-filter op het eerste veld.

**Alle scripts:** `bash -n` moet slagen.

### 8. `src/Commands/NetttVm06RepairHostnamesCommand.php` (nieuw) + `src/Support/Vm06NginxConfigParser.php` (nieuw)

Signature: `nettt:vm06-repair-hostnames {site? : bestandsnaam zonder .conf, bv. www.bestboats.nl} {--all} {--alias=*} {--dry-run}`

Registreren in `NetttToolsServiceProvider`. Werking per site:

1. Via SSH `sudo cat /etc/nginx/conf.d/<site>.conf` ophalen.
2. De parser splitst op top-level `server { … }`-blokken (brace-counting, commentaar en strings respecteren) en classificeert ze als `:80`, `:443`-hoofdblok (heeft `root`/`fastcgi_pass`) of `:443`-redirect (alleen `return`).
3. Hostnames bepalen: uit alle `server_name`-waarden plus `Vm06Hostnames`-regel op de bestandsnaam. Onbekende namen (bv. `mecona.n3ttt.nl` in `www.mecona.be.conf`) vragen met `select`: alias, redirect naar canonical of weglaten.
4. Nieuwe config opbouwen:
   - Blok 1, 2 en 3 opnieuw renderen met `Vm06NginxConfig`.
   - Het bestaande hoofdblok ongewijzigd behouden (maatwerk van bestboats, mecona, php-socket enz.), op `server_name <canonical> <aliassen>` na.
5. Certificaat-check: `openssl x509 -noout -ext subjectAltName -in /etc/dehydrated/certs/<canonical>/fullchain.pem` moet alle namen bevatten. Zo niet, dan stoppen met advies (`domains.txt` aanpassen en `dehydrated -c`).
6. Is het resultaat gelijk aan de huidige config, dan "voldoet al" en overslaan.
7. Diff tonen. Bij `--dry-run` stoppen, anders `confirm`.
8. Backup `…conf.bak-<ts>` in `/home/nettt/backups/nginx/`, uploaden, `nginx -t`, reload of rollback.
9. Curl-verificatie vanaf lokaal (`Http` met `withoutRedirecting()`): elke variant (http/https × alle namen) moet in precies één hop op `https://<canonical of alias>` uitkomen, en de canonical geeft 200.

`--all` loopt alle `*.conf` in `/etc/nginx/conf.d` af, behalve `00-default`, `default`, `fail2ban`, `php-fpm`, en geeft aan het eind een overzichtstabel.

### 9. Skills `resources/boost/skills/`

- **`nettt-vm06-new-site/SKILL.md`** (terug, kort): wrapt `nettt:vm06-new-site`. Bevat:
  - de hostname-tabel en het craithlab-voorbeeld;
  - `--alias`;
  - "APP_URL wordt automatisch `https://<canonical>`";
  - "nooit handmatig nginx-configs, `domains.txt` of `/home/nettt`-scripts bewerken; alleen via nettt-tools".
- **`nettt-vm06-change-domain/SKILL.md`** (terug): idem voor `nettt:vm06-change-domain`, met als voorbeeld de livegang `test.craithlab.com` → `www.craithlab.com --alias=store.craithlab.com --alias=qr.craithlab.com`.
- **`nettt-vm06-repair-hostnames/SKILL.md`** (nieuw): altijd eerst `--dry-run`, per site bevestigen, curl-matrix laten zien.
- **`nettt-release/SKILL.md`**: in de quality gate een check voor vm06-projecten. `APP_URL` in de productie-env moet de canonical host zijn (www bij apex). Wijkt die af, adviseer dan `nettt:vm06-repair-hostnames`.
- **`CLAUDE.md` en `AGENTS.md`**:
  - Skilltabel bijwerken (ook het ontbrekende `nettt-prepare`).
  - Sectie "Script workflow" uitbreiden met: `resources/vm06/nginx-site.conf.stub` is de bron van waarheid, de hostname-regel, en de server-template wordt niet meer gebruikt.
- De changelog-regel van 2026-05-01 blijft staan. De nieuwe changelog-entry legt uit dat de skills terug zijn met de hostname-regel.
- Verouderde kopieën in projecten worden bij `nettt:update` overschreven door `SkillsPublisher`.

### 10. Opruimen op vm06 (vóór het publiceren van de nieuwe scripts)

Maak `/home/nettt/archive/vm06-scripts-<YYYYMMDD>/` en:

- **Kopieer** (backup, blijven in gebruik): `addsite.sh`, `change-domain.sh`, `removesite.sh`, `create-db.sh`.
- **Verplaats** (niet meer nodig):
  - `/home/nettt/INSTRUCTIES` (verouderde handmatige procedure)
  - `/etc/nginx/conf.d/template` (vervangen door de stub in git)
  - `/home/nettt/www.nettt.nl.conf.proposed`
  - `/home/nettt/amwml.n3ttt.nl.conf.bak-20260917135027`
- **Laten staan:** `/etc/php-fpm.d/template` (nog in gebruik door `addsite.sh`), `/home/nettt/backups/`, `env-backups/`, SQL-dumps.

Verplaats `prompts/documentation/vm06-tools/INSTRUCTIES` in deze repo naar `prompts/_finished/`, of voeg bovenaan een regel "verouderd, zie nettt-tools commands" toe.

## Files Summary

| Bestand | Wijziging |
|---|---|
| `src/Support/Vm06Hostnames.php` | Nieuw: hostname-regel, normalisatie, validatie |
| `src/Support/Vm06NginxConfig.php` | Nieuw: rendert volledige vhost (http, redirect, hoofdblok) |
| `src/Support/Vm06NginxConfigParser.php` | Nieuw: splitst/classificeert bestaande configs |
| `src/Support/EnvFile.php` | Nieuw: gedeelde `.env`-key update/append |
| `src/Support/RemoteConnection.php` | `remoteDirectoryExists()` toegevoegd |
| `src/Commands/NetttVm06NewSiteCommand.php` | `--alias`, canonical overal, conf upload, nieuwe scriptargumenten |
| `src/Commands/NetttVm06ChangeDomainCommand.php` | `--alias`, DNS op alle namen, conf upload, nieuwe scriptargumenten |
| `src/Commands/NetttVm06RepairHostnamesCommand.php` | Nieuw: repair bestaande sites |
| `src/Commands/NetttStartCommand.php` | Voorbeeldteksten + alias-prompt |
| `src/NetttToolsServiceProvider.php` | Repair-commando registreren |
| `config/nettt-tools.php` | `vm06.nginx` (IP's, nginx_status allows) |
| `resources/vm06/nginx-site.conf.stub` | Nieuw: template uit vm06 naar git |
| `resources/vm06/addsite.sh` | Geüploade conf installeren, cert-namen als argumenten, exacte domains.txt |
| `resources/vm06/change-domain.sh` | Geen server_name-sed, conf installeren met backup/rollback, guards |
| `resources/vm06/removesite.sh` | Exacte domains.txt-verwijdering |
| `resources/boost/skills/nettt-vm06-new-site/SKILL.md` | Terug, met hostname-regel |
| `resources/boost/skills/nettt-vm06-change-domain/SKILL.md` | Terug, met hostname-regel |
| `resources/boost/skills/nettt-vm06-repair-hostnames/SKILL.md` | Nieuw |
| `resources/boost/skills/nettt-release/SKILL.md` | APP_URL-canonical check |
| `CLAUDE.md`, `AGENTS.md` | Skilltabel + script workflow |
| `tests/Unit/Support/Vm06HostnamesTest.php` | Nieuw |
| `tests/Unit/Support/Vm06NginxConfigTest.php` | Nieuw |
| `tests/Unit/Support/Vm06NginxConfigParserTest.php` | Nieuw, met fixtures |
| `tests/Fixtures/nginx/*.conf` | Echte confs: nettt (origineel), bestboats, mecona, craithlab, groenekruisleden |
| `tests/Feature/NetttVm06NewSiteCommandTest.php`, `…ChangeDomainCommandTest.php` | `--alias` optie, `Process::fake` voor upload/script |
| `tests/Feature/NetttVm06RepairHostnamesCommandTest.php` | Nieuw: dry-run, "voldoet al", rollback bij `nginx -t` fout |
| `changelog.md` | Groep "vm06 hostnames" |

## Implementation Order

1. Fixtures ophalen van vm06 (read-only): `template` en de confs van nettt (uit backup), bestboats, mecona, craithlab en groenekruisleden, naar `tests/Fixtures/nginx/`.
2. `Vm06Hostnames` + tests (dataset: `nettt.nl`, `www.nettt.nl`, `https://Nettt.nl/`, `test.craithlab.com`, `craithlab.com` + store/qr, `example.co.uk`, ongeldige alias `www.x.nl`/apex).
3. `nginx-site.conf.stub` + `Vm06NginxConfig` + tests (apex, subdomein, apex met aliassen; nooit `www.store…`).
4. `Vm06NginxConfigParser` + tests op fixtures (maatwerk in hoofdblok blijft behouden).
5. Shell-scripts aanpassen, `bash -n`.
6. New-site en change-domain commando's + gedeelde helpers + feature-tests.
7. Repair-commando + feature-tests.
8. `NetttStartCommand`, config, service provider.
9. Skills, CLAUDE.md/AGENTS.md, changelog.
10. `vendor/bin/pint`, `vendor/bin/pest`, daarna `/nettt-release minor`.
11. In `~/Herd/nettt`: `composer update nettt/nettt-tools`, `php artisan nettt:update`.
12. vm06-opruiming (stap 10 hierboven), daarna `php artisan nettt:vm06-publish-scripts --dry-run` en zonder `--dry-run`.
13. `php artisan nettt:vm06-repair-hostnames --all --dry-run` bekijken. Eerst `www.nettt.nl` (verwacht: voldoet al), daarna de afwijkende sites uit de audit één voor één.

## Verification

- `vendor/bin/pest` groen, `vendor/bin/pint` schoon, `bash -n resources/vm06/*.sh` zonder fouten.
- `php artisan nettt:vm06-new-site craithlab.com craithlab --alias=store.craithlab.com --dry-run` toont canonical `www.craithlab.com`, redirect `craithlab.com`, alias `store.craithlab.com`, en een gerenderde config zonder `www.store`.
- `php artisan nettt:vm06-new-site test.craithlab.com craithlab --dry-run` toont geen redirects en geen www.
- Na de repair geeft een curl-matrix over alle sites op vm06:
  - canonical `https://` → 200
  - elke andere variant (http/https, apex/www) → precies één 301 naar `https://<canonical>`
  - aliassen: `http://alias` → 301 `https://alias`, `https://alias` → 200
  - `http://<host>/.well-known/acme-challenge/x` → 404 (niet doorgestuurd)
- `sudo dehydrated -c` op vm06 zonder fouten (certificaatverlenging werkt nog).
- `sudo nginx -t` zonder nieuwe `conflicting server name`-warnings.
- `/home/nettt` bevat alleen nog de 4 actuele scripts. Oude versies, `INSTRUCTIES` en `template` staan in `/home/nettt/archive/vm06-scripts-<datum>/`.
