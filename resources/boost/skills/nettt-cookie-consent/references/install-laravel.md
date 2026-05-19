# Install — Laravel (Blade)

Doel: een Laravel 10/11/12/13 project voorzien van de cookie consent popup. `<SKILL>` = `~/.claude/skills/nettt-cookie-consent`, `<PROJECT>` = project-root.

## Stappen

### 1. Config publiceren

```bash
cp <SKILL>/assets/config/cookie-consent.php <PROJECT>/config/cookie-consent.php
```

### 2. Vertalingen kopiëren

Kopieer alleen de geselecteerde talen. Laravel-conventie:

```bash
mkdir -p <PROJECT>/lang/nl <PROJECT>/lang/de
cp <SKILL>/assets/lang/nl/cookie-consent.php <PROJECT>/lang/nl/cookie-consent.php
cp <SKILL>/assets/lang/de/cookie-consent.php <PROJECT>/lang/de/cookie-consent.php
# EN/FR analoog
```

In oudere installs (Laravel ≤ 8) heet de map `resources/lang/<locale>` — pas paden daar op aan.

Stem `privacy_policy_url` in elk lang-bestand af op de daadwerkelijke route in dit project.

### 3. Frontend assets

```bash
mkdir -p <PROJECT>/resources/js/components <PROJECT>/resources/css/components
cp <SKILL>/assets/js/_cookies.js <PROJECT>/resources/js/components/_cookies.js
cp <SKILL>/assets/css/cookieconsent.css <PROJECT>/resources/css/components/cookieconsent.css
```

Importeer `_cookies.js` in `resources/js/app.js` (vóór `Alpine.start()` als Alpine in dit project draait):

```js
import './components/_cookies.js';
```

Voeg de CSS toe — afhankelijk van projectstijl (`@import` in `app.css`, of een entry in `vite.config.js`).

### 4. Blade-componenten

```bash
mkdir -p <PROJECT>/resources/views/components/cookie-consent
cp <SKILL>/assets/templates/blade/popup.blade.php.stub <PROJECT>/resources/views/components/cookie-consent/popup.blade.php
cp <SKILL>/assets/templates/blade/youtube.blade.php.stub <PROJECT>/resources/views/components/cookie-consent/youtube.blade.php
cp <SKILL>/assets/templates/blade/footer-link.blade.php.stub <PROJECT>/resources/views/components/cookie-consent/footer-link.blade.php
cp <SKILL>/assets/templates/blade/gtm-head.blade.php.stub <PROJECT>/resources/views/components/cookie-consent/gtm-head.blade.php
```

Geen ServiceProvider nodig — Blade vindt anonymous components onder `resources/views/components/` automatisch.

### 5. Layout integreren

Open de master-layout (vaak `resources/views/layouts/app.blade.php` of `resources/views/components/layout.blade.php`).

**In `<head>`** — vóór andere tracking scripts:

```blade
<x-cookie-consent.gtm-head :gtm-id="config('services.gtm.id')" />
```

Voeg de config-key toe in `config/services.php`:

```php
'gtm' => [
    'id' => env('GTM_ID'),
],
```

en in `.env`:

```
GTM_ID=GTM-XXXXXXX
```

Als er geen GTM is, laat `GTM_ID` leeg — het component doet dan niets.

**In de footer** — verplicht:

```blade
<x-cookie-consent.footer-link />
```

**Vlak vóór `</body>`**:

```blade
<x-cookie-consent.popup />
```

De popup gebruikt `@push('scripts')`. Zorg dat de layout een `@stack('scripts')` heeft, meestal vlak vóór `</body>`:

```blade
@stack('scripts')
```

### 6. Cookies-/privacy-pagina plaatsen

Verplicht — link-doel van de "About cookies"-tab en juridisch vereist. Zie `references/cookies-pagina.md` sectie **Laravel** voor de complete handleiding. Kort:

```bash
mkdir -p <PROJECT>/resources/content <PROJECT>/resources/views/pages
cp <SKILL>/assets/content/markdown/cookies-en-privacy.*.md <PROJECT>/resources/content/
cp <SKILL>/assets/content/laravel/cookies.blade.php.stub <PROJECT>/resources/views/pages/cookies.blade.php
```

Plak het routes-snippet uit `<SKILL>/assets/content/laravel/routes-snippet.php` in `routes/web.php`. De route gebruikt `Str::markdown()` (geen extra packages nodig) en kiest automatisch de juiste md-file op basis van `app()->getLocale()`.

### 7. Build en verifiëren

```bash
cd <PROJECT>
npm run build   # of npm run dev
```

Loop de checklist uit `SKILL.md` Fase 4 door.

## YouTube-gebruik

```blade
<x-cookie-consent.youtube url="https://www.youtube.com/embed/dQw4w9WgXcQ" />
```

## Veelvoorkomende valkuilen

- **`Class "Component" not found`** → Blade ziet anonymous components alleen onder `resources/views/components/`. Controleer paden.
- **`@stack('scripts')` ontbreekt in layout** → de Alpine-component-definitie wordt dan niet uitgevoerd. Voeg `@stack('scripts')` toe.
- **`__('cookie-consent.x')` geeft de key terug i.p.v. de vertaling** → lang-bestand niet onder `lang/<locale>/`, of `app.locale` is verkeerd ingesteld.
- **Popup re-flash bij elke pagina** → cookie wordt niet bewaard. Controleer in DevTools dat `cookie_consent_<locale>` aangemaakt wordt; let op `path=/` en geen `Secure`-blokkade op localhost.
- **In een Inertia/SPA-stack**: het Alpine-component werkt prima, maar zorg dat het popup-component op de root-layout staat en niet binnen een Inertia-page (anders unmount/remount per pagina).
