# Persistence — localStorage vs cookies

De skill biedt beide. Default = localStorage.

## Wanneer localStorage?

**Aanbevolen voor nagenoeg alle gevallen.**

- ✅ Geen cookie-consent-vraagstuk (functionele voorkeur, maar omdat het geen cookie is, valt het buiten het cookieformeel-debat).
- ✅ Geen netwerk-overhead bij elk request.
- ✅ Eenvoudige JSON-serialisatie.
- ❌ Niet beschikbaar in eerste server-render (FOUC mogelijk).
- ❌ Niet bereikbaar in SSR / Inertia / Livewire server-roundtrips.

**Mitigatie voor FOUC**: een tiny blocking inline-script in `<head>` (zie `alpine-state.md` — "FOUC voorkomen").

## Wanneer cookies?

- ✅ Server-side renderbaar — class kan al op `<html>` staan vóór HTML naar de browser gaat.
- ✅ Werkt met Inertia / Livewire / Statamic-statisch-caching zonder client-script.
- ❌ Verzendt elk request mee in headers (overhead, vooral op high-traffic sites).
- ❌ AVG: voor strikt functionele cookies geen consent nodig, maar sommige juristen interpreteren dat anders — wees voorbereid op vragen.

## Cookie-AVG-status (kort)

**EU AVG / ePrivacy**: cookies "strikt noodzakelijk" voor de gevraagde dienst zijn vrijgesteld van consent. Een toggle die de gebruiker bewust aanzet om de site beter te kunnen lezen valt daar redelijkerwijs onder — analoog aan een language-cookie. **Maar** dit is een interpretatie; sommige toezichthouders willen elke cookie in de consent-banner zien.

**Praktisch**:
- localStorage omzeilt het hele debat.
- Bij cookies: noem ze in je cookie-overzicht als "functioneel — geen consent nodig", documenteer waarom.

## API — `window.a11yPrefs`

Beide implementaties (`prefs-localstorage.js`, `prefs-cookies.js`) exposeren dezelfde API:

```js
window.a11yPrefs.get(key)        // → unknown (JSON-parsed value or null)
window.a11yPrefs.set(key, value) // value wordt JSON-serialized
```

Dit voorkomt dat Alpine.store een if-else nodig heeft per persistence-keuze.

## JSON-serialisatie cruciaal

Het oorspronkelijke `dezorggroep`-patroon slaat strings op:

```js
setCookie('contrast_mode', contrast, 365);  // → "true" of "false"
// Later:
contrast = getCookie('contrast_mode') == 'true';  // string-vergelijking nodig
```

Dat werkt, maar is foutgevoelig. Een vergeten `== 'true'` ergens en je hebt een bug die er pas uitkomt bij refresh. JSON-parsen is robuuster:

```js
set(key, value) { localStorage.setItem(`a11y_${key}`, JSON.stringify(value)); }
get(key) {
  try { return JSON.parse(localStorage.getItem(`a11y_${key}`)); }
  catch { return null; }
}
```

Nu kun je later booleans, getallen of objecten opslaan zonder bugjacht.

## Migratie-pad

Voor projecten die al de oude cookie-aanpak hebben (`contrast_mode='true'`):

```js
// In a11y-prefs.js, fallback op oude keys
function migrateLegacy() {
  const legacy = document.cookie.match(/contrast_mode=true/);
  if (legacy) {
    a11yPrefs.set('contrast', true);
    document.cookie = 'contrast_mode=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
  }
  // idem voor bigger_font_mode
}
```

Eenmalig draaien bij init, daarna is de oude cookie weg.
