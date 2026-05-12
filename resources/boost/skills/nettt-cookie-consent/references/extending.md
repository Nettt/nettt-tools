# Extending — recepten

## Eigen categorie toevoegen

De popup rendert dynamisch één toggle per categorie in de config. Voeg een key toe (bv. `preferences`) en de popup toont hem automatisch.

**Laravel / Statamic** — in `config/cookie-consent.php`:

```php
'preferences' => [
    'required' => false,
    'order' => 2,
    'consent_signals' => [
        'personalization_storage' => 'granted',
    ],
],
```

Voeg in **elk** lang-bestand (`lang/<locale>/cookie-consent.php`) toe:

```php
'preferences_title' => 'Voorkeuren',
'preferences_description' => 'Voorkeuren-cookies onthouden je keuzes (taal, regio).',
```

Voeg in `locale_defaults` per locale een waarde toe als je een non-default wilt:

```php
'locale_defaults' => [
    '*' => [
        'necessary' => true,
        'preferences' => false,
        'statistics' => false,
        'marketing' => false,
    ],
    ...
],
```

**Vanilla** — analoog in `config.js` en `translations.js`.

## Vimeo-wrapper (variant van YouTube)

Kopieer `youtube.blade.php` of `_youtube.antlers.html` naar `vimeo.blade.php` / `_vimeo.antlers.html` en pas de `iframe`-src en placeholder-tekst aan. Het consent-pattern (`x-data="{ allowed: ... }"` + `@consent-changed.window`) blijft identiek.

```blade
@props(['url'])
<div
    x-data="{ allowed: window.getCookieConsent('marketing') }"
    @consent-changed.window="allowed = $event.detail.categories.marketing === true"
    ...
>
    <template x-if="allowed">
        <iframe src="https://player.vimeo.com/video/{{ $url }}" ...></iframe>
    </template>
    ...
</div>
```

## Google Maps embed

Maps gebruikt cookies voor ad-personalization — koppel hem aan `marketing` (zelfde wrapper-pattern), of maak een aparte `maps` categorie.

```blade
<div
    x-data="{ allowed: window.getCookieConsent('marketing') }"
    @consent-changed.window="allowed = $event.detail.categories.marketing === true"
>
    <template x-if="allowed">
        <iframe src="https://www.google.com/maps/embed?pb=..." ...></iframe>
    </template>
    <template x-if="!allowed">
        <div class="bg-gray-200 p-6 text-center">
            <p>{{ __('cookie-consent.google_maps') }}</p>
            <button @click="$dispatch('open-cookie-consent')">{{ __('cookie-consent.change_settings') }}</button>
        </div>
    </template>
</div>
```

## Een arbitrair script gateen op consent

Voor scripts die niet via GTM laden (Hotjar, Intercom, Facebook Pixel buiten GTM, …):

```html
<script>
    function loadHotjar() {
        if (!window.getCookieConsent('marketing')) return;
        // Hotjar-init code hier
    }

    window.addEventListener('DOMContentLoaded', loadHotjar);
    window.addEventListener('consent-changed', function (e) {
        if (e.detail.categories.marketing) loadHotjar();
    });
</script>
```

`loadHotjar` moet idempotent zijn — bouw een `loaded`-flag in zodat het script niet twee keer initialiseert.

## Accent-kleur per project

`--cc-accent` is een CSS-variabele met fallback `#e70082`. Overschrijf hem in de project-CSS:

```css
:root {
    --cc-accent: #2563eb;   /* blauw */
}
```

Werkt over alle drie de varianten (Antlers/Blade/Vanilla) want de CSS-bestanden en templates gebruiken allemaal `var(--cc-accent)`.

## Cookie-duur aanpassen

In `config/cookie-consent.php`:

```php
'cookie_duration' => 180,   // dagen
```

In vanilla `config.js`:

```js
cookieDuration: 180,
```

## Eigen accept-flow (bv. expliciete "save" knop in plaats van auto-save)

De popup volgt nu het patroon: klik op `acceptAll` / `acceptSelection` / `deny` ⇒ direct opslaan en sluiten. Wil je een tussenstap (bv. een confirmation), wrap dan de drie methodes in een `pendingChoice`-state en split `saveAndApply()` zodat `saveConsent` en `applyConsent` apart aangeroepen worden bij een aparte bevestig-knop. Het Alpine-component zit in dezelfde template, dus inline aanpassen is straightforward.
