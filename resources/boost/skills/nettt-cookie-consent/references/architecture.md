# Architectuur

## Componenten

| Onderdeel | Verantwoordelijkheid |
|---|---|
| `_cookies.js` | `setCookie` / `getCookie` / `eraseCookie` op `window`. Wordt in elke variant geladen. |
| `cookieconsent.css` | Toggle-switch styling. Definieert CSS-variabele `--cc-accent`. |
| Popup-template (Antlers/Blade/HTML) | Modal-UI met tabs, toggles, accept/deny-knoppen + ingebakken Alpine-component (`cookieConsent()`). |
| Lang-bestanden (`cookie-consent.php`) of `translations.js` | 4 talen (NL/DE/EN/FR), 44 keys per taal. Wordt door PHP via `__()` / `{{ trans }}` of door JS via `CC_T(key)` opgehaald. |
| GTM head-snippet | Initialiseert `gtag('consent', 'default', …)` met locale-specifieke denied-defaults, leest een eventueel bestaande consent-cookie en stuurt `gtag('consent', 'update', …)` vóór GTM laadt. |
| YouTube/Maps wrapper | Voorbeeld-pattern dat checkt of marketing-consent is gegeven en reageert op `consent-changed`. |

## Event-systeem

| Event | Naar wie | Wanneer | Detail |
|---|---|---|---|
| `open-cookie-consent` | popup-component | Wanneer de gebruiker op de footer-knop of een "settings wijzigen"-knop klikt | geen detail |
| `consent-changed` | iedereen die er naar luistert | Direct na accept/deny in de popup | `{ categories: { necessary, statistics, marketing, … } }` |

Beide gebruiken `window.dispatchEvent(new CustomEvent(...))`. Luisteren met `@event.window="..."` (Alpine) of `window.addEventListener(event, ...)` (vanilla JS).

## Cookie-opslag

- **Naam**: `cookie_consent_<locale>` (bv. `cookie_consent_nl`, `cookie_consent_de`). Iedere taal heeft een eigen cookie zodat een gebruiker die naar een andere taal switcht opnieuw kan kiezen.
- **Inhoud**: URL-encoded JSON: `{ id, timestamp, categories: { … } }`.
- **TTL**: standaard 365 dagen (`cookie_duration` in de config).
- **Path**: `/`.
- **Secure-flag**: niet gezet (werkt ook op `http://localhost`). Browsers vereisen `Secure` niet voor first-party cookies zonder `SameSite=None`.

## Google Consent Mode v2

Het GTM head-snippet draait deze sequentie:

1. `gtag('consent', 'default', deniedDefaults)` — met de juiste locale-defaults. `analytics_storage` is in elke taal `denied`, zodat statistiek pas start als de bezoeker de categorie Statistiek aanzet. Let op: een CMP-tag in GTM (bijvoorbeeld een oude Cookiebot-template) zet zijn eigen `default` en overschrijft deze. Verwijder zo'n tag bij de installatie.
2. `gtag('set', 'ads_data_redaction', true)`.
3. Bestaande cookie lezen — als de gebruiker eerder al toestemming heeft gegeven, direct `gtag('consent', 'update', signals)` voordat GTM laadt. Hierdoor fire'n GTM-tags meteen met de juiste consent-state, zonder flash van blokkering.
4. GTM-script laden.

In de popup zelf wordt na accept/deny `gtag('consent', 'update', …)` opnieuw aangeroepen plus een `consent_updated` event in `window.dataLayer` gepusht (handig voor GTM-triggers).

### Mapping categorie → consent_signals

De `categories`-config bevat per categorie een `consent_signals`-array. Bij accept van die categorie worden alle daarin gemapte signals op `granted` gezet. Bij deny vallen ze terug op de denied-defaults van die locale.

Voorbeeld — accept `marketing` betekent: `ad_storage`, `ad_user_data`, `ad_personalization` en `personalization_storage` worden `granted`.

## Cache- en first-paint-gedrag

- Het GTM head-snippet zet de denied-defaults synchroon voordat GTM laadt — `<head>` blokkeert kort, maar het zorgt dat Google tags meteen met de juiste consent-state vuren.
- De popup zelf wordt via Alpine `x-cloak` verborgen tot Alpine is opgestart, anders flasht hij in beeld voor `init()` is gedraaid.
- De popup-component zit binnen `{{ once }}` (Antlers) / `@once` (Blade) zodat het Alpine-component-script maar één keer in een pagina komt, ook als de partial meerdere keren wordt geïncludeerd.

## Layout-volgorde (alle varianten)

```
<head>
  ... meta, vite, fonts ...
  <link rel="stylesheet" href="cookieconsent.css">   (of via bundle)
  <script src="_cookies.js"></script>                 (vóór de gtm-head)
  GTM head-snippet                                    (optioneel)
</head>
<body>
  ... site content ...
  <footer>
    ... cookie preferences link ...
  </footer>
  Popup-include                                       (vlak vóór </body>)
  Alpine.js                                           (na popup-include zodat init() runt)
</body>
```
