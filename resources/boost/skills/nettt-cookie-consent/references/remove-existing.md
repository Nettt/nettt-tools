# Bestaande cookie-oplossing verwijderen

Twee popups naast elkaar is altijd fout: dubbele cookies, gebroken Consent Mode, dubbele banners. Verwijder de bestaande **vóór** installatie van deze skill.

Deze reference beschrijft één specifiek recept (Cookiebot) en een algemene aanpak voor al het andere.

## 1. Cookiebot — specifiek recept

### Detectie

```bash
grep -rEl 'cookiebot' \
    --include='*.php' --include='*.html' --include='*.blade.php' --include='*.antlers.html' \
    --include='*.js' --include='*.vue' --include='*.json' --include='*.yaml' --include='*.yml' \
    <PROJECT> 2>/dev/null
```

Veelvoorkomende sporen:

- **Loader-script** in `<head>`: `<script src="https://consent.cookiebot.com/uc.js" data-cbid="...">` of `cdn.cookiebot.com`.
- **CookieDeclaration-widget**: `<div id="CookieDeclaration">…</div>` of een `<script src="https://consent.cookiebot.com/.../cd.js">` op een cookies-/privacy-pagina.
- **Statamic globals / Laravel config**: een veld `cbid`, `cookiebot_id`, `data_cbid` of vergelijkbaar.
- **Per-script gating**: `<script type="text/plain" data-cookieconsent="statistics">…</script>` — dit `type="text/plain"` + `data-cookieconsent`-pattern is Cookiebot-specifiek; Cookiebot herschrijft die naar `type="text/javascript"` ná consent.

### Verwijder-stappen

Toon eerst de gebruiker een lijst van wat gevonden is en vraag bevestiging. Daarna:

1. **Loader-script weg** — verwijder elke `<script src="...consent.cookiebot.com/uc.js" ...>` en `<script src="...cdn.cookiebot.com/...">` uit layouts (`layout.antlers.html`, `app.blade.php`, of waar ze ook staan).
2. **Per-script gating opheffen** — voor elke `<script type="text/plain" data-cookieconsent="...">`:
   - Verwijder `type="text/plain"` (zodat het script weer normaal werkt).
   - Verwijder het `data-cookieconsent`-attribuut.
   - **Belangrijk**: het script werkt na verwijderen direct, zonder consent-gate. Dat is precies de bedoeling — deze skill gebruikt Google Consent Mode (via GTM) of het `consent-changed`-event in plaats van per-script gating. Scripts die marketing-/analytics-consent vereisen moeten via GTM lopen, niet direct in de pagina.
   - Als een script niet via GTM loopt en wél consent-afhankelijk moet zijn: pas het pattern uit `references/extending.md` toe ("Een arbitrair script gateen op consent").
3. **CookieDeclaration-widget weg** — verwijder `<div id="CookieDeclaration">` en bijbehorende `<script src=".../cd.js">` uit alle templates/content. Vervang door een handmatige tekst op de cookies-pagina (de skill levert geen vervangende widget — een eigen lang-string of CMS-blok volstaat).
4. **Config opruimen** — verwijder `cbid`/`cookiebot_id`-velden uit Statamic globals (`content/globals/*.yaml`), uit `.env`, of uit blueprint-yaml-bestanden onder `resources/blueprints/`.
5. **Re-scan**:
   ```bash
   grep -rEl 'cookiebot|CookieDeclaration|data-cookieconsent' --include='*' <PROJECT> 2>/dev/null
   ```
   Verwacht: geen output (behalve eventueel in `vendor/` of `node_modules/` — die mag je negeren).

### Wat NIET verwijderen

- GTM zelf (`<script src="https://www.googletagmanager.com/gtm.js?id=...">`) — die blijft. De skill voegt zijn eigen Consent-Mode-init toe vóór GTM via de `gtm-head` partial/component.
- Eventueel een GA4-script dat los van Cookiebot bestaat — laat staan, GTM/Consent Mode handelt de consent-state af.

## 2. Andere oplossingen — algemene aanpak

Voor providers buiten Cookiebot weet de skill niet automatisch hoe ze verwijderd moeten worden. Doe een brede grep en laat de gebruiker beslissen.

### Detectie

```bash
# Brede scan, exclusief vendor/node_modules
grep -rEli 'cookie.?consent|cookie.?banner|cookie.?popup|cookie.?notice|gdpr.?consent|consent.?manager' \
    --include='*.php' --include='*.html' --include='*.blade.php' --include='*.antlers.html' \
    --include='*.js' --include='*.vue' --include='*.json' \
    <PROJECT> 2>/dev/null | grep -v 'node_modules\|vendor/'

# Composer en NPM
grep -iE 'cookie|consent' <PROJECT>/composer.json <PROJECT>/package.json 2>/dev/null
```

### Workflow

1. **Verzamel hits** — bestanden + (indien zinvol) de paar regels rondom de match.
2. **Toon aan de gebruiker**: "Ik vond cookie-gerelateerde code in deze bestanden, maar ik herken de provider niet. Wil je dat ik per bestand met je doorloop wat er weg moet?"
3. **Per bestand**:
   - Lees de relevante regels.
   - Vraag: weg / behouden / aanpassen?
   - Voer pas uit na bevestiging.
4. **Composer/npm packages** — als er een package in `composer.json` of `package.json` staat die niet van deze skill is, vraag de gebruiker of die weg mag (`composer remove ...` / `npm uninstall ...`).
5. **Re-scan** met dezelfde grep om te bevestigen dat het schoon is.

### Belangrijke valkuilen bij de algemene aanpak

- **Valspositieven**: een grep op `cookie` matcht ook bv. `cookie()`-helpers in Laravel voor session-cookies, of `Cookie::` facade-calls. Filter die eruit met de gebruiker samen — dat is normale framework-code, geen consent-banner.
- **De skill zelf**: als deze skill al eerder is geïnstalleerd, vinden de greps `config/cookie-consent.php`, `resources/views/components/cookie-consent/`, en `lang/<locale>/cookie-consent.php`. Negeer die.
- **`spatie/laravel-cookie-consent`**: die package heeft óók een `config/cookie-consent.php`. Lees het bestand eerst — als er `Spatie\CookieConsent\…` of een `package_class`-key in staat, is het Spatie. Laat de gebruiker beslissen of die er uit mag (`composer remove spatie/laravel-cookie-consent` en `rm -rf resources/views/vendor/cookie-consent`).

## Algemene waarborgen

- **Toon vóór delete**. Altijd een lijst/diff laten zien aan de gebruiker.
- **Geen automatische commit**. Laat de gebruiker zelf `git diff` doen en committen.
- **GTM blijft staan**. Alleen de cookie-consent-laag eromheen gaat eruit.
- **Stale `gtag('consent', 'default', …)`-calls** in inline-scripts: verwijderen — de skill plaatst zijn eigen via de `gtm-head` partial/component.
