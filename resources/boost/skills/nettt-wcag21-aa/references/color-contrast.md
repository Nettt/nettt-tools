# Color contrast — Tailwind variant + SCSS strategieën

De contrast-toggle voegt class `.contrast` toe op `<html>`. Daar hangen we CSS-overrides aan.

## Tailwind variant (v3)

In `tailwind.config.cjs` plugins-array:

```js
const plugin = require('tailwindcss/plugin')

module.exports = {
  // …
  plugins: [
    plugin(function ({ addVariant }) {
      addVariant('contrast', '.contrast.contrast &')
    }),
  ],
}
```

De dubbele `.contrast.contrast` verhoogt de specificity zodat hij standaard Tailwind utilities overrulet zonder `!important`. Gebruik in HTML:

```html
<div class="bg-brand-blue text-white contrast:bg-black contrast:text-white">
```

## Tailwind v4 variant

In `app.css`:

```css
@import 'tailwindcss';

@variant contrast (.contrast.contrast &);
```

Gebruik identiek: `contrast:bg-black`.

## Drie strategieën voor de override

### Strategie 1 — Black/white (zoals dezorggroep)

Alle brand-kleuren → zwart of wit. Maximale contrast, totaal verlies van brand-identity. Makkelijk en gegarandeerd AAA.

```scss
.bg-brand-primary,
.bg-brand-secondary,
.bg-brand-tertiary {
  @apply contrast:bg-black;
}

.text-brand-primary,
.text-brand-secondary,
.text-brand-tertiary {
  @apply contrast:text-black;
}

img,
.bg-cover {
  @apply contrast:grayscale;
}
```

### Strategie 2 — Inverse palette

Donkere kleuren → wit, lichte kleuren → zwart. Behoudt structuur (waar was donker, waar was licht) maar verliest hue.

```scss
.bg-brand-dark    { @apply contrast:bg-white; }
.text-brand-dark  { @apply contrast:text-white; }
.bg-brand-light   { @apply contrast:bg-black; }
.text-brand-light { @apply contrast:text-black; }
```

### Strategie 3 — High-contrast brand palette

Behoud hue, verhoog luminantie-verschil. Brand blijft herkenbaar maar haalt ≥7:1. Vereist een tweede kleurpalet (`brand-hc-primary`, etc.).

```scss
.bg-brand-primary { @apply contrast:bg-brand-hc-primary; }
```

Definieer in Tailwind:

```js
theme: {
  extend: {
    colors: {
      'brand-primary': '#354190',
      'brand-hc-primary': '#0a0e2a', // 16.8:1 op wit
    },
  },
},
```

Valideer met `tools/contrast-check.mjs`.

## Veelvoorkomende overrides die altijd geconfigureerd moeten worden

```scss
/* Gradients neutraliseren */
.bg-gradient-brand {
  @apply contrast:bg-black contrast:bg-none;
}

/* Scrollbar */
.contrast,
.contrast * {
  scrollbar-color: #000 #fff !important;
}

/* Images desaturate */
img,
.bg-cover,
video {
  @apply contrast:grayscale;
}

/* Hover states: vervang kleur-hover door underline */
a:hover,
button:hover {
  @apply contrast:hover:underline;
}

/* Focus ring blijft zichtbaar in contrast-mode */
.contrast :focus-visible {
  outline: 2px solid #000 !important;
  outline-offset: 2px;
}
```

## Niet-Tailwind projecten

Werkt ook in vanilla SCSS / CSS:

```scss
.contrast {
  .bg-brand-primary { background-color: #000; }
  .text-brand-primary { color: #000; }
  img { filter: grayscale(100%); }
}
```

Zorg dat selectors specifiek genoeg zijn — gebruik desnoods `.contrast.contrast` of cascade-layers (`@layer contrast { … }`).
