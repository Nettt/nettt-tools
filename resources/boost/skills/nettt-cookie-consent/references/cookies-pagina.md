# Cookies-pagina (meertalig)

De skill levert een complete cookie-/privacy-pagina in vier talen, qua categorieën en toon afgestemd op de popup zelf. De pagina is bereikbaar via de `privacy_policy_url`-link in de "About cookies"-tab van de popup en is verplicht voor de meeste juridische kaders (AVG/GDPR, TTDSG, CNIL).

## Bestanden in deze skill

```
assets/content/
├── markdown/
│   ├── cookies-en-privacy.nl.md      # plain markdown, universeel
│   ├── cookies-en-privacy.de.md
│   ├── cookies-en-privacy.en.md
│   └── cookies-en-privacy.fr.md
├── statamic/
│   └── cookies-en-privacy.md          # Statamic Bard-format entry (NL)
├── laravel/
│   ├── cookies.blade.php.stub         # Blade-view die markdown rendert (stub i.v.m. Boost-render)
│   └── routes-snippet.php             # route-definitie per locale
└── vanilla/
    ├── cookies-en-privacy.nl.html     # losse HTML-pagina per taal
    ├── cookies-en-privacy.de.html
    ├── cookies-en-privacy.en.html
    └── cookies-en-privacy.fr.html
```

## Statamic

Statamic kent twee scenario's voor meertalige content:

### A. Single-site (één locale)

Eén pagina volstaat — meestal NL. Plaats het Bard-entry rechtstreeks:

```bash
cp <SKILL>/assets/content/statamic/cookies-en-privacy.md <PROJECT>/content/collections/pages/cookies-en-privacy.md
```

Het bestand bevat geen `id`, `author` of `updated_at` — die genereert Statamic bij eerste toegang via CP. Open daarna via CP → Collections → Pages om eventueel te bewerken.

**Pas in `lang/<locale>/cookie-consent.php`** de `privacy_policy_url` aan zodat hij naar `/cookies-en-privacy` wijst (de auto-gegenereerde slug).

### B. Multi-site (meerdere locales)

Statamic 5/6 met multi-site slaat entries op in subfolders per site. Configuratie staat in `resources/sites.yaml`:

```yaml
default:
  name: NL
  locale: nl_NL
  url: /
de:
  name: DE
  locale: de_DE
  url: /de/
fr:
  name: FR
  locale: fr_FR
  url: /fr/
```

De default-site staat in `content/collections/pages/`, secundaire sites in `content/collections/pages/<site-handle>/`.

**Stap 1** — plaats het NL-entry voor de default-site:

```bash
cp <SKILL>/assets/content/statamic/cookies-en-privacy.md <PROJECT>/content/collections/pages/cookies-en-privacy.md
```

**Stap 2** — maak voor elke extra site via CP een **localised version** van diezelfde entry (CP → de pagina openen → top-right site-switcher → "Localize"). De CP genereert dan een nieuw bestand in `content/collections/pages/<site-handle>/` met dezelfde `id` (gekoppeld via `origin`). Plak de inhoud uit `assets/content/markdown/cookies-en-privacy.<locale>.md`.

Alternatief (zonder CP, handmatig): kopieer het Bard-entry, wijzig `title` en alle `text:`-velden naar de doel-taal, en voeg een `origin:`-veld toe dat verwijst naar de UUID van het origineel.

**Stap 3** — controleer dat `privacy_policy_url` in elk lang-bestand wijst naar de URL die voor die site geldt. Bij URL-prefix `/de/` wordt dat bijvoorbeeld `/de/cookies-und-datenschutz`. Zet de juiste slug op het entry in CP.

### C. Antlers template

Geen aparte template nodig — een standaard `page.antlers.html` template die `{{ richtext }}` rendert volstaat. Als de blueprint van `pages` `richtext` nog niet kent (oudere installs), gebruik `{{ content }}` of voeg het veld toe via CP → Blueprints.

## Laravel

### A. Markdown-renderer (aanbevolen)

Plaats de markdown-bronnen in `resources/content/`:

```bash
mkdir -p <PROJECT>/resources/content
cp <SKILL>/assets/content/markdown/cookies-en-privacy.*.md <PROJECT>/resources/content/
```

Plaats de Blade view:

```bash
mkdir -p <PROJECT>/resources/views/pages
cp <SKILL>/assets/content/laravel/cookies.blade.php.stub <PROJECT>/resources/views/pages/cookies.blade.php
```

Voeg de route toe — open `routes/web.php` en plak de snippet uit `<SKILL>/assets/content/laravel/routes-snippet.php`. De snippet leest de juiste md-file via `app()->getLocale()` en valt terug op NL als de doel-locale ontbreekt.

`Str::markdown()` zit standaard in Laravel — geen extra packages nodig.

Pas in `lang/<locale>/cookie-consent.php` de `privacy_policy_url` aan op `route('cookies')` of de hardcoded `/cookies`-URL die je gebruikt.

### B. Eigen content-management

Heeft het project al een CMS-laag (Filament, Nova, Statamic-as-package, etc.)? Maak dan via dat CMS een "cookies"-pagina aan per locale en plak de inhoud van de markdown-bronnen. De skill levert alleen de tekstuele content, geen koppeling met een CMS.

### C. Locale-routing strategieën

Drie veelgebruikte patronen in Laravel:

1. **URL-prefix per taal** (`/nl/cookies`, `/de/cookies`) — gebruik `Route::prefix('{locale}')->middleware('setlocale')->group(...)`. De middleware zet `app()->setLocale($locale)`. De single `/cookies`-route uit het snippet werkt dan correct binnen elke prefix.
2. **Subdomeinen per taal** (`nl.example.com`, `de.example.com`) — gebruik `Route::domain('{locale}.example.com')`. Idem.
3. **Sessie/cookie locale** zonder URL-onderscheid — niet aanbevolen voor SEO maar werkt: gebruiker switcht via dropdown, locale komt uit sessie. Cookies-pagina is dan altijd `/cookies` en de inhoud verandert met de sessie-locale.

## Vanilla / static

Plaats de 4 HTML-bestanden onder een eigen route-prefix per taal:

```bash
mkdir -p <PROJECT>/cookies <PROJECT>/de/cookies <PROJECT>/en/cookies <PROJECT>/fr/cookies
cp <SKILL>/assets/content/vanilla/cookies-en-privacy.nl.html <PROJECT>/cookies/index.html
cp <SKILL>/assets/content/vanilla/cookies-en-privacy.de.html <PROJECT>/de/cookies/index.html
cp <SKILL>/assets/content/vanilla/cookies-en-privacy.en.html <PROJECT>/en/cookies/index.html
cp <SKILL>/assets/content/vanilla/cookies-en-privacy.fr.html <PROJECT>/fr/cookies/index.html
```

Of bij static-site-generators (Astro, 11ty, Hugo): plaats elk bestand in de juiste locale-folder volgens de conventie van de generator.

De HTML-files bevatten alleen het `<article>`-blok — wrap ze in je eigen layout (header, footer, dezelfde footer-link voor cookie-preferences).

Pas in `translations.js` van de popup de `privacy_policy_url` aan per taal als je andere paden gebruikt dan de defaults.

## Inhoudelijke afstemming met de popup

De pagina-tekst gebruikt **exact dezelfde categorieën** als de popup: noodzakelijk / statistiek / marketing. Voeg je een categorie toe in `config/cookie-consent.php` of `config.js`, voeg dan ook een sectie toe aan de cookies-pagina in elke taal — anders is de pagina incompleet.

De pagina noemt geen specifieke partnerlijst, IP-bewaartermijnen of personalia van de site-eigenaar. Voor strikte AVG-compliance wil je dat uitbreiden — zie `architecture.md` voor het verschil tussen een cookieverklaring (deze pagina) en een volledige privacyverklaring (vaak een aparte pagina). De skill levert alleen de cookieverklaring; de privacyverklaring blijft buiten scope.

## Footer-link consistentie

De cookies-pagina is bereikbaar via:

- De "About cookies"-tab van de popup (link `:link` met `privacy_policy_url`).
- Eventueel een eigen menu-item in de footer naast de cookie-preferences-knop.

Beide moeten dezelfde URL gebruiken — check dat `privacy_policy_url` in `lang/<locale>/cookie-consent.php` (of `translations.js` voor vanilla) per taal correct staat ingesteld.
