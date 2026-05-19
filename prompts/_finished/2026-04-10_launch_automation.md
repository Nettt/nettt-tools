# Plan: Automatisering VM06 Project Launch & Domain Management

## Context

Het opzetten van een nieuw project op vm06 is een handmatig proces van ~14 stappen (DNS, SSH scripts, Envoyer configureren, SSH keys, hooks kopiëren, environment, deployen, auto-deploy). Dit automatiseren we tot een `nettt:launch` command en een `nettt:domain` command voor domeinwijzigingen. Werk gebeurt op feature branch `feature/launch-automation`.

## Changes

### 1. EnvoyerService (`src/Services/EnvoyerService.php`) — Nieuw

API client voor Envoyer (https://envoyer.io/api). Gebruikt Laravel's `Http` facade met expliciete error handling via `EnvoyerApiException`. Token uit `ENVOYER_API_TOKEN` in `.env`.

Methoden: `createProject()`, `addServer()`, `getServerPublicKey()`, `refreshServerConnection()`, `createDeploymentHooks()`, `updateEnvironment()`, `deploy()`, `enablePushToDeploy()`, `updateServerDeploymentPath()`, `findProjectByDeploymentPath()`, `getProject()`, `listProjects()`.

Deployment hooks zijn hardcoded (identiek voor alle projecten):
1. "Bash deploy" (action_id 2, after): `php artisan nettt:start --deploy`
2. "Invalidate and warm cache" (action_id 4, after): `php artisan nettt:start --optimize`

### 2. EnvoyerApiException (`src/Exceptions/EnvoyerApiException.php`) — Nieuw

Custom exception met HTTP status, response body, en de actie die mislukte.

### 3. NetttLaunchCommand (`src/Commands/NetttLaunchCommand.php`) — Nieuw

Interactief command `nettt:launch` met `--dry-run` optie. Flow:
1. Gather info (project naam, repo, branch, PHP versie, database)
2. Pre-flight checks (domein bestaat niet op server, project niet in Envoyer, SSH werkt)
3. DNS reminder (handmatig bij Nedcenter)
4. Server setup via SSH (`addsite.sh`, optioneel `create-db.sh`)
5. Envoyer setup via API (project, server, SSH key exchange, hooks)
6. Environment configuratie
7. Eerste deployment
8. Push-to-deploy activeren
9. Samenvatting

Ontwerpprincipes: geen spinners, expliciete feedback bij elke stap, fail-fast, bevestiging tussen fasen.

### 4. NetttDomainCommand (`src/Commands/NetttDomainCommand.php`) — Nieuw

Command `nettt:domain` met `--dry-run` optie. Flow:
1. Gather info (oud/nieuw domein)
2. Pre-flight checks
3. DNS reminder
4. Server changes via SSH (`change-domain.sh`)
5. Envoyer update (deployment path + monitor URL)
6. Reminders (lokale .env, Envoyer environment)

### 5. Config (`config/nettt-tools.php`) — Wijzigen

Envoyer sectie toevoegen met `token` uit env.

### 6. Service Provider (`src/NetttToolsServiceProvider.php`) — Wijzigen

`EnvoyerService` als singleton registreren, nieuwe commands registreren.

## Files Summary

| Bestand | Actie |
|---------|-------|
| `src/Services/EnvoyerService.php` | Nieuw |
| `src/Exceptions/EnvoyerApiException.php` | Nieuw |
| `src/Commands/NetttLaunchCommand.php` | Nieuw |
| `src/Commands/NetttDomainCommand.php` | Nieuw |
| `config/nettt-tools.php` | Wijzigen |
| `src/NetttToolsServiceProvider.php` | Wijzigen |
| `tests/Unit/Services/EnvoyerServiceTest.php` | Nieuw |
| `tests/Feature/NetttLaunchCommandTest.php` | Nieuw |
| `tests/Feature/NetttDomainCommandTest.php` | Nieuw |

## Implementation Order

1. `EnvoyerApiException` + `EnvoyerService`
2. Config uitbreiding + service provider registratie
3. `NetttLaunchCommand`
4. `NetttDomainCommand`
5. Tests
6. Handmatig testen met echt project

## Verification

1. `./vendor/bin/pest` — alle tests groen
2. `php artisan nettt:launch --dry-run` — doorloop zonder wijzigingen
3. Handmatige test met echt project op vm06
4. `php artisan nettt:domain --dry-run` — doorloop zonder wijzigingen
5. Handmatige test domeinwijziging
