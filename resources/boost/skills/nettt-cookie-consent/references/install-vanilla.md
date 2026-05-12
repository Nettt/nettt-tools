# Install — Vanilla / static site

Doel: een static HTML-site of niet-PHP-stack (Astro, 11ty, Hugo, plain HTML) voorzien van de cookie consent popup. `<SKILL>` = `~/.claude/skills/nettt-cookie-consent`, `<PROJECT>` = project-root.

De vanilla-variant heeft géén runtime translation-system zoals Laravel/Statamic. Alle vier de talen worden meegeladen via `translations.js` (~8 KB) en de actieve taal wordt gehaald uit `<html lang="...">`.

## Stappen

### 1. Bestanden kopiëren

Kies een asset-locatie binnen het project, bv. `/assets/cookie-consent/`.

```bash
mkdir -p <PROJECT>/assets/cookie-consent
cp <SKILL>/assets/js/_cookies.js                          <PROJECT>/assets/cookie-consent/_cookies.js
cp <SKILL>/assets/css/cookieconsent.css                   <PROJECT>/assets/cookie-consent/cookieconsent.css
cp <SKILL>/assets/templates/vanilla/config.js             <PROJECT>/assets/cookie-consent/config.js
cp <SKILL>/assets/templates/vanilla/translations.js       <PROJECT>/assets/cookie-consent/translations.js
cp <SKILL>/assets/templates/vanilla/popup.html            <PROJECT>/assets/cookie-consent/popup.html
cp <SKILL>/assets/templates/vanilla/footer-link.html      <PROJECT>/assets/cookie-consent/footer-link.html
cp <SKILL>/assets/templates/vanilla/youtube-wrapper.html  <PROJECT>/assets/cookie-consent/youtube-wrapper.html
cp <SKILL>/assets/templates/vanilla/gtm-head.html         <PROJECT>/assets/cookie-consent/gtm-head.html
```

### 2. HTML-paginas wijzigen

Op elke pagina waar de popup moet werken, doe het volgende:

#### A. `<html lang="...">` correct zetten

```html
<html lang="nl">     <!-- of de, en, fr -->
```

De popup leest dit attribuut om de juiste taal en `denied_defaults` te kiezen.

#### B. In `<head>` — laad CSS en config, optioneel GTM

```html
<link rel="stylesheet" href="/assets/cookie-consent/cookieconsent.css">
<script src="/assets/cookie-consent/config.js"></script>
<script src="/assets/cookie-consent/translations.js"></script>
<script src="/assets/cookie-consent/_cookies.js"></script>

<!-- Optioneel: GTM (kopieer gtm-head.html inline en vul GTM-XXXXXXX in) -->
```

Voor GTM: open `gtm-head.html`, vervang `GTM-XXXXXXX` door het werkelijke id en plak de hele `<script>...</script>` in `<head>`. Sla over als er geen GTM is.

#### C. Vlak vóór `</body>` — popup en Alpine

```html
<!-- Cookie consent popup -->
<!-- (paste contents of /assets/cookie-consent/popup.html here, OR use a server-side include if your stack supports it) -->

<!-- Alpine.js — load AFTER the popup -->
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
```

Heeft het project een templating-systeem (Astro, 11ty, Hugo, Nunjucks)? Gebruik een include:
- Astro: `<Fragment set:html={popupHtml} />`
- 11ty/Nunjucks: `{% include "popup.html" %}`
- Hugo: `{{ partial "popup.html" . }}`

#### D. In de footer — verplicht

Voeg de cookie-preferences-knop toe waar de footer staat:

```html
<!-- contents of /assets/cookie-consent/footer-link.html -->
```

### 3. Per locale aanpassen

`<html lang="de">` ⇒ popup laadt Duits + Duitse strikte denied-defaults + cookie `cookie_consent_de`.

Als de site meerdere talen heeft, zorg dat elke language-versie van de pagina het juiste `lang`-attribuut heeft.

### 4. Accent-kleur overschrijven (optioneel)

Voeg ergens in je eigen CSS toe:

```css
:root {
    --cc-accent: #ff5722;   /* eigen merkkleur */
}
```

### 5. Cookies-/privacy-pagina plaatsen

Verplicht — link-doel van de "About cookies"-tab en juridisch vereist. Zie `references/cookies-pagina.md` sectie **Vanilla / static** voor route-suggesties. Kort:

```bash
mkdir -p <PROJECT>/cookies <PROJECT>/de/cookies <PROJECT>/en/cookies <PROJECT>/fr/cookies
cp <SKILL>/assets/content/vanilla/cookies-en-privacy.nl.html <PROJECT>/cookies/index.html
cp <SKILL>/assets/content/vanilla/cookies-en-privacy.de.html <PROJECT>/de/cookies/index.html
cp <SKILL>/assets/content/vanilla/cookies-en-privacy.en.html <PROJECT>/en/cookies/index.html
cp <SKILL>/assets/content/vanilla/cookies-en-privacy.fr.html <PROJECT>/fr/cookies/index.html
```

Wrap elk bestand in je eigen layout (header/footer met de cookie-preferences-knop). Pas `privacy_policy_url` in `translations.js` aan op de daadwerkelijke paden.

### 6. Verifiëren

1. Open de pagina in de browser.
2. Popup verschijnt bij eerste bezoek.
3. Klik op accept/deny — DevTools > Application > Cookies toont `cookie_consent_<locale>`.
4. Klik op de footer-knop — popup opent opnieuw.
5. Wijzig `<html lang>` en herlaad — popup-tekst en cookie-naam veranderen.

## Veelvoorkomende valkuilen

- **`window.CC_T is not a function`** → `translations.js` is niet (of te laat) geladen. Volgorde: config.js → translations.js → _cookies.js → popup HTML → Alpine.
- **`x-data="cookieConsent()"` doet niets** → Alpine.js is niet geladen, of geladen vóór de popup-HTML (Alpine scant alleen wat al in de DOM staat). Plaats `<script defer src="...alpine...">` ná de popup-HTML.
- **Popup verschijnt niet bij eerste bezoek** → controleer of `_cookies.js` is geladen; zonder `window.getCookie` werkt het Alpine-component niet.
- **GTM laadt zonder consent-respect** → `gtm-head.html` moet in `<head>` staan, na `config.js`, en vóór elke andere tracking-script.
- **CSP / strict CSP** → de popup gebruikt een inline `<script>`. Bij strict CSP moet je dit script extraheren naar een eigen `.js`-bestand en het via `<script src=...>` laden.
