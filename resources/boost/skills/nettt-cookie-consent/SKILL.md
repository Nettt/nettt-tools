---
name: nettt-cookie-consent
description: Installeer de Nettt cookie consent popup in Statamic-, Laravel- of vanilla/static projecten. Bevat Google Consent Mode v2, per-locale juridische defaults (NL = soepel, DE/FR = strikt), Alpine.js event-systeem, per-taal cookies en NL/DE/EN/FR vertalingen. Gebruik bij verzoeken als "voeg cookie popup toe", "cookie consent installeren", "cookiebanner inrichten", "AVG/GDPR popup", "Google Consent Mode aanzetten".
license: MIT
metadata:
  author: Nettt
---

# Nettt cookie consent

Deze skill kopieert een productie-klare cookie consent popup naar het doelproject. De popup ondersteunt vier talen (NL/DE/EN/FR), Google Consent Mode v2 en stuurt een `consent-changed` window event af zodat embeds (YouTube, Google Maps, etc.) zonder pagina-refresh kunnen reageren op een keuze.

## Workflow

### Fase 0 — Detecteer bestaande cookie-oplossing

**Doe dit ALTIJD eerst.** Twee popups naast elkaar = dubbele cookies, gebroken Consent Mode, verwarde gebruiker.

#### Stap A — Specifieke Cookiebot-check

Cookiebot komt het meest voor en heeft een vast verwijder-recept. Scan op:

```bash
grep -rEl 'cookiebot' \
    --include='*.php' --include='*.html' --include='*.blade.php' --include='*.antlers.html' \
    --include='*.js' --include='*.vue' --include='*.json' --include='*.yaml' --include='*.yml' \
    <PROJECT> 2>/dev/null
```

**Bij een hit**: meld het aan de gebruiker, toon de bestanden, en volg het Cookiebot-recept in `references/remove-existing.md`. Vraag bevestiging vóór elke verwijdering.

#### Stap B — Algemene scan op andere oplossingen

Voer een brede grep uit op alles wat met cookies/consent te maken heeft:

```bash
grep -rEli 'cookie.?consent|cookie.?banner|cookie.?popup|cookie.?notice|gdpr.?consent|consent.?manager' \
    --include='*.php' --include='*.html' --include='*.blade.php' --include='*.antlers.html' \
    --include='*.js' --include='*.vue' --include='*.json' \
    <PROJECT> 2>/dev/null | grep -v 'node_modules\|vendor/'
```

Check ook:

```bash
grep -iE 'cookie|consent' <PROJECT>/composer.json <PROJECT>/package.json 2>/dev/null
```

**Bij hits die NIET van deze skill zijn**: gebruik `AskUserQuestion` om de gebruiker te laten beslissen — je weet niet automatisch wat het is. Toon de bestanden + relevante regels en stel deze vraag:

```
Vraag: Ik vond cookie-gerelateerde code in [aantal] bestanden ([lijst]).
       Ik weet niet welke oplossing dit is. Wat moet er gebeuren?
Opties:
- "Toon mij de bestanden en help mij beslissen" — claude laat de hits zien, vraagt per bestand of het weg moet.
- "Verwijderen — ik weet zeker dat het oud is" — verwijder alle gevonden bestanden/regels.
- "Laat staan, installeer ernaast" — afgeraden, maar mogelijk.
- "Stoppen — ik ruim het eerst zelf op" — break uit de skill.
```

Voer **niets blindelings uit**. Toon altijd een diff/preview vóór delete, vraag confirmatie, en commit niet automatisch.

### Fase 1 — Detecteer projecttype

Voer deze checks uit in de project-root:

1. **Statamic** — er bestaat een `composer.json` waarin `statamic/cms` staat. Verifieer via `grep -l statamic/cms composer.json` of door het bestand te lezen.
2. **Laravel (zonder Statamic)** — er bestaat een `composer.json` met `laravel/framework` maar geen `statamic/cms`.
3. **Vanilla / static** — geen `composer.json`, of een puur frontend-project (Vite/Astro/HTML).

Bij twijfel: vraag het de gebruiker met `AskUserQuestion`.

### Fase 2 — Vraag het noodzakelijke aan de gebruiker

Stel deze vragen (in één `AskUserQuestion`-aanroep):

1. **Welke talen activeren?** — default NL+DE. Opties: alleen NL, NL+DE, NL+DE+EN, NL+DE+EN+FR. De skill kopieert alleen geselecteerde lang-bestanden.
2. **Google Tag Manager id?** — formaat `GTM-XXXXXXX`, of "later" / "geen GTM". Bij "geen GTM": skip de gtm-head snippet volledig.
3. **Accent-kleur?** — hex-waarde voor `--cc-accent`. Default `#e70082` (nettt-pink). Wordt toegevoegd aan de globale CSS of `:root`.
4. **Privacy-pagina URL** (optioneel per taal) — de skill zet defaults `/cookies-en-privacy` (NL) etc. in de lang-bestanden; de gebruiker kan ze later aanpassen. Vraag alleen of dit nu al bekend is.

### Fase 3 — Volg de juiste install-reference

Lees en volg het juiste stappenplan:

- **Statamic** → `references/install-statamic.md`
- **Laravel** → `references/install-laravel.md`
- **Vanilla / static** → `references/install-vanilla.md`

**Cookies-/privacy-pagina is verplicht onderdeel.** Elke install-reference verwijst aan het eind naar `references/cookies-pagina.md` voor het neerzetten van de meertalige content-pagina (juridisch vereist voor AVG/GDPR/TTDSG/CNIL, en linkdoel van de "About cookies"-tab in de popup).

Elk install-document beschrijft exact welke files uit `assets/` waarheen gekopieerd worden, welke regels in welke layout/footer ingevoegd moeten worden, en hoe Vite/asset-bundling geconfigureerd moet zijn.

**Verplicht onderdeel van elke install**: de footer-link. De cookie preferences-knop moet ALTIJD in de footer van de site staan. Detecteer het footer-template; bij Statamic vaak `resources/views/layout.antlers.html` of een `_footer`-partial; bij Laravel meestal `resources/views/layouts/app.blade.php` of vergelijkbaar; bij vanilla: vraag welk bestand de footer bevat.

### Fase 4 — Verifiëren

Na install:

1. Build de assets (Statamic/Laravel: `npm run build` of `npm run dev`).
2. Open de site in de browser (Herd: `https://<project>.test`).
3. Controleer:
   - De popup verschijnt bij eerste bezoek.
   - De footer-knop opent de popup opnieuw.
   - Na Accept All / Deny verdwijnt de popup zonder reload.
   - In DevTools > Application > Cookies staat `cookie_consent_<locale>` met geldige JSON.
   - In DevTools > Network: bij GTM-installatie verschijnt `gtm.js` met de juiste consent-state.
4. Schakel taal om (Statamic: andere site-locale; Laravel: `app()->setLocale(...)`; vanilla: `<html lang="...">`) — controleer dat de popup-tekst meeverandert en dat een aparte `cookie_consent_<nieuwe_locale>`-cookie wordt aangemaakt.

## Asset-locaties binnen deze skill

```
assets/
├── config/cookie-consent.php       # Laravel/Statamic PHP-config
├── lang/{nl,de,en,fr}/cookie-consent.php
├── js/_cookies.js                  # window.setCookie/getCookie/eraseCookie
├── css/cookieconsent.css           # toggle styling, --cc-accent variabele
├── templates/
│   ├── antlers/   # Statamic: _popup, _youtube, _footer-link, _gtm-head
│   ├── blade/     # Laravel: popup, youtube, footer-link, gtm-head
│   └── vanilla/   # Static: popup.html, config.js, translations.js, footer-link, youtube-wrapper, gtm-head
└── content/
    ├── markdown/  # Plain markdown per taal (universeel)
    ├── statamic/  # Bard-format entry (NL, kant-en-klaar)
    ├── laravel/   # Blade-view + routes-snippet
    └── vanilla/   # HTML-pagina per taal
```

## Verdere documentatie

- `references/architecture.md` — hoe events, opslag en Google Consent Mode v2 samenwerken.
- `references/cookies-pagina.md` — de meertalige cookies-/privacy-pagina plaatsen (Statamic single- en multi-site, Laravel met Markdown-renderer, vanilla HTML per taal).
- `references/extending.md` — eigen categorieën toevoegen, Vimeo/Maps/Spotify wrappers, scripts buiten GTM gateen.
- `references/remove-existing.md` — Cookiebot verwijderen (specifiek recept) + algemene aanpak voor andere bestaande oplossingen.
- `references/translations.md` — een 5e taal toevoegen of strings aanpassen.

## Belangrijke aandachtspunten

- **Niets project-specifieks** in de skill — geen nettt-pink hardcoding (gaat via `--cc-accent`), geen verwijzingen naar `n3ttt.nl` of bedrijfs-routes.
- **Statistiek pas na toestemming**: `analytics_storage` staat in elke taal standaard op `denied`. De Nederlandse uitzondering voor analytische cookies geldt alleen bij een strikt privacyvriendelijke inrichting (geen gegevens delen, geen koppeling met Google Ads of andere diensten), en daar voldoet een gewone GA4-installatie die aan Ads hangt niet aan. Een bezoeker die weigert, moet ook echt niets krijgen. Zet het alleen op `granted` als de klant aantoonbaar zo'n privacyvriendelijke inrichting heeft, en haal dan de schakelaar Statistiek weg.
- **Geen `location.reload()`** na accept/deny. Embeds reageren via het `consent-changed` window event.
- **Footer-link is verplicht** bij elke install. De gebruiker moet later zijn cookie-keuze kunnen wijzigen.
- **GTM is optioneel**: als de gebruiker geen GTM-id heeft, sla de gtm-head snippet volledig over. De popup werkt zelfstandig.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
