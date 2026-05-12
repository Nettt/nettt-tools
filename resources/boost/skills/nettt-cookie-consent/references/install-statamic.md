# Install — Statamic (Antlers)

Doel: een Statamic 5/6 project voorzien van de cookie consent popup. Gebruik de variabele `<SKILL>` voor `~/.claude/skills/nettt-cookie-consent` en `<PROJECT>` voor de project-root.

## Stappen

### 1. Config publiceren

```bash
cp <SKILL>/assets/config/cookie-consent.php <PROJECT>/config/cookie-consent.php
```

Pas eventueel `cookie_duration` of de `denied_defaults` aan op het project (zie `architecture.md`).

### 2. Vertalingen kopiëren

Kopieer alleen de talen die de gebruiker heeft gekozen. Standaard NL+DE; voeg EN/FR toe indien gewenst.

```bash
mkdir -p <PROJECT>/lang/nl <PROJECT>/lang/de
cp <SKILL>/assets/lang/nl/cookie-consent.php <PROJECT>/lang/nl/cookie-consent.php
cp <SKILL>/assets/lang/de/cookie-consent.php <PROJECT>/lang/de/cookie-consent.php
# Voor EN/FR analoog
```

Pas in elk lang-bestand `privacy_policy_url` aan op de daadwerkelijke pagina-URL in dit project.

### 3. Frontend assets

```bash
mkdir -p <PROJECT>/resources/js/components <PROJECT>/resources/css/components
cp <SKILL>/assets/js/_cookies.js <PROJECT>/resources/js/components/_cookies.js
cp <SKILL>/assets/css/cookieconsent.css <PROJECT>/resources/css/components/cookieconsent.css
```

Voeg de import toe in `resources/js/site.js` (boven aan, vóór `Alpine.start()`):

```js
import './components/_cookies.js';
```

Voeg de CSS toe — afhankelijk van projectstijl een `@import` in `site.css` of een entry in `vite.config.js`. Voor een Tailwind v4-project:

```css
/* resources/css/site.css */
@import './components/cookieconsent.css';
```

Overschrijf eventueel de accent-kleur door `--cc-accent` op `:root` opnieuw te definiëren in de project-CSS.

### 4. Templates

```bash
mkdir -p <PROJECT>/resources/views/components/cookie-consent
cp <SKILL>/assets/templates/antlers/_popup.antlers.html <PROJECT>/resources/views/components/cookie-consent/_popup.antlers.html
cp <SKILL>/assets/templates/antlers/_youtube.antlers.html <PROJECT>/resources/views/components/cookie-consent/_youtube.antlers.html
cp <SKILL>/assets/templates/antlers/_footer-link.antlers.html <PROJECT>/resources/views/components/cookie-consent/_footer-link.antlers.html
cp <SKILL>/assets/templates/antlers/_gtm-head.antlers.html <PROJECT>/resources/views/components/cookie-consent/_gtm-head.antlers.html
```

### 5. Layout integreren

Open het hoofd-layout-bestand (meestal `resources/views/layout.antlers.html`).

**In `<head>`** — direct na de Vite-include, vóórdat andere tracking scripts vuren:

```antlers
{{ partial:components/cookie-consent/gtm-head gtm_id="{advanced_settings:google_tagmanager_id}" }}
```

Pas `advanced_settings:google_tagmanager_id` aan naar de plek waar het GTM-id in dit project staat (kan ook een global of config-key zijn). Geef een lege string als er geen GTM is — de partial doet dan niets.

**In de footer** — verplicht — voeg de cookie-preferences-knop toe:

```antlers
{{ partial:components/cookie-consent/footer-link }}
```

Plaats deze in een bestaande `<ul>` als `<li>` als de footer een lijst gebruikt, anders gewoon inline.

**Vlak vóór `</body>`** — laad de popup zelf:

```antlers
{{ partial:components/cookie-consent/popup }}
```

### 6. Cookies-/privacy-pagina plaatsen

Verplicht — de "About cookies"-tab van de popup linkt hiernaar en het is juridisch vereist. Zie `references/cookies-pagina.md` sectie **Statamic** voor single- vs multi-site stappen. Kort:

```bash
cp <SKILL>/assets/content/statamic/cookies-en-privacy.md <PROJECT>/content/collections/pages/cookies-en-privacy.md
```

Bij een multi-site project: maak via CP per site een localised version en plak de inhoud uit `<SKILL>/assets/content/markdown/cookies-en-privacy.<locale>.md`.

### 7. Build en verifiëren

```bash
cd <PROJECT>
npm run build   # of npm run dev tijdens development
```

Open de site (Herd: `https://<projectnaam>.test`). Loop de checklist uit `SKILL.md` Fase 4 door.

## Veelvoorkomende valkuilen

- **`{{ trans key="..." }}` werkt niet** → vertaalbestanden niet onder `lang/<locale>/cookie-consent.php` geplaatst, of de `lang`-folder heet `resources/lang/` in oudere installs. Controleer wat de gebruikte Laravel-versie verwacht.
- **Popup verschijnt niet** → check of `{{ vite }}` met `_cookies.js` is geladen vóór de popup-partial; Alpine moet ná `_cookies.js` starten.
- **GTM laadt zonder respect voor consent** → de gtm-head partial moet vóór alle andere tracking scripts in `<head>` staan. Controleer met DevTools dat `gtag('consent', 'default', …)` is uitgevoerd vóór `gtm.js`.
- **`site:short_locale` is leeg** in een single-site install → vervang in `_popup.antlers.html` en `_gtm-head.antlers.html` door een vaste locale-string of door `app:locale`.
