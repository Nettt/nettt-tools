# Alpine state-patronen

Twee patronen om de a11y-state te beheren. Kies één.

## Patroon A — Inline `x-data` op `<html>` (1-op-1 dezorggroep)

Compact en server-renderbaar (geen FOUC als initiële waarde direct uit cookie komt):

```html
<html lang="nl"
      x-data="{ contrast: false, bigger_font: false }"
      :class="{ 'contrast': contrast, 'bigger_font': bigger_font }"
      x-init="
        contrast = getCookie('contrast_mode') === 'true';
        bigger_font = getCookie('bigger_font_mode') === 'true';
      ">
```

**Voordeel**: één regel, geen aparte JS-file nodig.
**Nadeel**: state niet bereikbaar buiten componenten die binnen deze `x-data` scope vallen. Geen `aria-pressed` reflectie elders zonder `x-data` te nesten of `$root` te gebruiken.

## Patroon B — `Alpine.store('a11y')` (aanbevolen)

Globale store, overal bereikbaar, makkelijk te testen:

```js
document.addEventListener('alpine:init', () => {
  Alpine.store('a11y', {
    contrast: false,
    bigger_font: false,
    init() {
      this.contrast = window.a11yPrefs.get('contrast') === true;
      this.bigger_font = window.a11yPrefs.get('bigger_font') === true;
      this.apply();
    },
    toggle(key) {
      this[key] = !this[key];
      window.a11yPrefs.set(key, this[key]);
      this.apply();
    },
    apply() {
      const html = document.documentElement;
      html.classList.toggle('contrast', this.contrast);
      html.classList.toggle('bigger_font', this.bigger_font);
    },
  });
});
```

Gebruik in templates:

```html
<button type="button"
        @click="$store.a11y.toggle('contrast')"
        :aria-pressed="$store.a11y.contrast.toString()">
  Contrast
</button>
```

**Voordeel**: overal bereikbaar, één bron van waarheid, makkelijk uit te breiden.
**Nadeel**: korte flits mogelijk tussen DOM-render en Alpine-init. Mitigatie: zet de class al server-side op `<html>` op basis van cookie/header.

## FOUC voorkomen (Flash Of Unstyled Content)

Als je de toggle wil zien wérken bij eerste paint:

### Met cookies (server-renderbaar)

In Blade-layout:

```blade
<html lang="{{ app()->getLocale() }}"
      class="{{ request()->cookie('a11y_contrast') === 'true' ? 'contrast' : '' }} {{ request()->cookie('a11y_bigger_font') === 'true' ? 'bigger_font' : '' }}">
```

In Antlers-layout (vereist een custom tag of YAML-front-matter passage — eenvoudigste is een tiny inline-script):

```html
<html lang="nl" id="html-root">
<head>
  <script>
    (function() {
      var m = document.cookie.match(/a11y_contrast=true/);
      if (m) document.documentElement.classList.add('contrast');
      var b = document.cookie.match(/a11y_bigger_font=true/);
      if (b) document.documentElement.classList.add('bigger_font');
    })();
  </script>
```

### Met localStorage (alleen client)

Plaats een tiny blocking script bovenaan `<head>`, vóór Alpine laadt:

```html
<script>
  (function() {
    try {
      var p = JSON.parse(localStorage.getItem('a11y_prefs') || '{}');
      var c = document.documentElement.classList;
      if (p.contrast) c.add('contrast');
      if (p.bigger_font) c.add('bigger_font');
    } catch (e) {}
  })();
</script>
```

Dit is een van de zeldzame gevallen waarin een synchroon inline script in `<head>` gerechtvaardigd is.

## `x-cloak` om labels niet te zien flikkeren

```html
<button @click="$store.a11y.toggle('contrast')" :aria-pressed="$store.a11y.contrast.toString()">
  <span x-show="!$store.a11y.contrast">Contrast verhogen</span>
  <span x-show="$store.a11y.contrast" x-cloak>Normaal contrast</span>
</button>
```

Vereist deze CSS één keer globaal:

```css
[x-cloak] { display: none !important; }
```
