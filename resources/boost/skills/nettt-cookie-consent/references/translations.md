# Translations

De skill levert standaard vier talen: **NL** (basis), **DE**, **EN**, **FR**.

## Keys per taal

Elke taal heeft 27 keys, gegroepeerd in:

- **Tabs** — `tab_consent`, `tab_about`
- **Consent-tab** — `consent_title`, `consent_text`, `<category>_title`, `<category>_description` (per categorie in config)
- **Knoppen** — `deny`, `accept_selection`, `accept_all`
- **About-tab** — `about_title`, `about_text`, `about_more` (bevat `:link`-placeholder), `privacy_policy`, `privacy_policy_url`
- **Misc** — `always_active`
- **Placeholders voor embeds** — `youtube_placeholder_title`, `youtube_placeholder_text`, `google_maps`, `change_settings`

Voeg een nieuwe key toe? Dan moet je hem in **alle** talen toevoegen.

## Per-locale juridische defaults

| Locale | analytics_storage default | Reden |
|---|---|---|
| `*` (NL fallback) | `denied` | De NL-uitzondering voor analytische cookies geldt alleen bij een strikt privacyvriendelijke inrichting. Een GA4-installatie die aan Google Ads hangt valt daar niet onder, dus statistiek pas na toestemming. |
| `de` | `denied` | DE TTDSG/GDPR vereist expliciete opt-in voor élke niet-essentiële cookie, ook analytics. |
| `fr` | `denied` | FR CNIL-richtlijnen analoog aan TTDSG. |
| `en` (valt onder `*`) | `denied` | Valt onder de fallback. |

Pas dit aan in `config/cookie-consent.php` (Laravel/Statamic) of `config.js` (vanilla) onder `denied_defaults`.

## Nieuwe taal toevoegen (bv. Italiaans `it`)

### Laravel / Statamic

1. Maak `lang/it/cookie-consent.php` aan. Kopieer een bestaand bestand en vertaal alle keys.
2. Voeg `it` toe aan `denied_defaults` en `locale_defaults` in `config/cookie-consent.php`. Zet `analytics_storage` op `denied`, tenzij de klant aantoonbaar een strikt privacyvriendelijke analytics-inrichting heeft die in dat land zonder toestemming mag.
3. Geen template-wijzigingen nodig — de popup haalt de actieve taal uit `app()->getLocale()` (Laravel) of `site:short_locale` (Statamic) en kiest de juiste defaults.
4. Test door `app()->setLocale('it')` of door de site-locale in Statamic op `it` te zetten.

### Vanilla

1. Open `assets/cookie-consent/translations.js` en voeg een `it: { … }` blok toe met alle vertaalde keys.
2. Open `assets/cookie-consent/config.js` en voeg `it: { … }` toe aan zowel `deniedDefaults` als `localeDefaults`.
3. Zet `<html lang="it">` op de IT-versie van de site.

## `privacy_policy_url` per taal

Het lang-bestand bevat `privacy_policy_url` met een default als `/cookies-en-privacy` (NL) of `/de/cookie-erklaerung`. Pas dit aan op de daadwerkelijke route in het project — vaak heeft elke taal zijn eigen URL-slug.

In Statamic kun je de URL ook dynamisch maken door in het lang-bestand een placeholder te zetten en in de popup-template een `{{ entry_url }}`-lookup te doen, maar default is een statische string voldoende.

## `about_more` placeholder

`about_more` bevat `:link` — die wordt door de popup vervangen door een `<a href="<privacy_policy_url>">` met de tekst van `privacy_policy`. Wijzig de zin gerust per taal, maar laat `:link` intact.

## Sleutels niet hardcoded — categorieën

`<category>_title` en `<category>_description` zijn dynamisch. Voeg je `preferences` toe in de config, dan moet je `preferences_title` en `preferences_description` in elke taal toevoegen, anders toont de popup de raw key.
