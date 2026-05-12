# ARIA-patronen voor toggle-UI en navigatie

## Toggle-knoppen — `aria-pressed`

Een knop die een AAN/UIT-staat heeft (zoals de contrast-toggle) moet screenreaders die staat communiceren:

```html
<button type="button"
        @click="$store.a11y.toggle('contrast')"
        :aria-pressed="$store.a11y.contrast.toString()"
        aria-label="Verhoog contrast">
  <svg aria-hidden="true">…</svg>
  <span>Contrast</span>
</button>
```

Screenreader leest dit als: *"Verhoog contrast, toggle-knop, niet gedrukt"* of *"… gedrukt"*.

**Let op**: `aria-pressed` moet `"true"` of `"false"` als string zijn (geen JS-boolean). Vandaar `.toString()`.

**Niet** `aria-checked` — dat is voor checkboxes/radios. **Niet** `role="switch"` — dat veranderen de stem-uitspraak in sommige screenreaders, gebruik alleen als de toggle visueel ook een switch is.

## Submenu's — `aria-expanded`

Een knop die een submenu opent/sluit:

```html
<button @click="open = !open"
        :aria-expanded="open.toString()"
        aria-controls="submenu-products">
  Producten
</button>
<ul id="submenu-products" x-show="open">…</ul>
```

`aria-controls` is optioneel maar netjes — het koppelt knop aan target.

## Decoratieve SVG's — `aria-hidden="true"`

Iconen die naast tekst staan zijn decoratief. Niet door screenreader voorlezen:

```html
<button>
  <svg aria-hidden="true" focusable="false">…</svg>
  <span>Zoeken</span>
</button>
```

`focusable="false"` voorkomt dat IE/oude Edge er Tab-focus op zet.

## Iconen zonder tekst — `aria-label`

Knop met alleen een icoon:

```html
<button aria-label="Sluit menu">
  <svg aria-hidden="true">…</svg>
</button>
```

## Live regions — `aria-live`

Voor dynamische meldingen (succes-toast, fout-banner):

```html
<div aria-live="polite" role="status">
  <p x-text="message"></p>
</div>
```

- `polite` — kondigt aan wanneer de gebruiker niet bezig is met typen
- `assertive` — onderbreekt direct (alleen voor kritieke fouten)
- `role="status"` is impliciet `polite`; `role="alert"` is `assertive`

## Skip de checkbox/radio-patronen

Voor formulieren met checkbox/radio: gebruik **native** `<input type="checkbox">` en `<input type="radio">` met een `<label>`. Geen ARIA nodig. ARIA is voor cases waar HTML-semantiek tekortschiet, niet als vervanging.

## `aria-label` vs zichtbare tekst

- Als er **zichtbare tekst** is die de knop beschrijft → gebruik die als naam (impliciet via `<button>Tekst</button>`).
- Als er **geen** zichtbare tekst is (alleen icoon) → `aria-label`.
- Als de zichtbare tekst **te beknopt** is voor context → `aria-label` (let op: vervangt de zichtbare tekst voor screenreaders).

Niet allebei tegelijk gebruiken op manier die conflicteert. Tools als axe DevTools flaggen dit.

## Verificatie

Test met **VoiceOver (Mac)** of **NVDA (Windows)**:

1. Tab naar elke knop.
2. Screenreader moet zeggen: **rol** (button), **naam** (label/tekst), **status** (pressed/expanded indien van toepassing).
3. Gebruik `Ctrl+Option+Cmd+H` (VoiceOver) om koppen te navigeren — koppen-hiërarchie moet kloppen.
