# Focus management (WCAG 2.4.7, 2.1.1, 2.1.2)

## `focus-visible` — alleen ring bij toetsenbord-focus

De moderne aanpak: `:focus-visible` activeert alleen bij toetsenbord-focus, niet bij muis-click. Daarmee blijft de UI clean voor muisgebruikers maar duidelijk voor toetsenbordgebruikers.

```scss
*:focus { outline: none; }

*:focus-visible {
  outline: 2px solid var(--focus-ring, #2563eb);
  outline-offset: 2px;
  border-radius: 2px;
}
```

In Tailwind v3/v4:

```html
<button class="focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2">
```

**Belangrijk**: `focus:outline-none` is **alleen veilig** in combinatie met `focus-visible:ring-*`. Zonder ring = WCAG-fail.

## In contrast-mode

Default Tailwind ring is een specifieke blauwtint die in `.contrast`-modus mogelijk niet onderscheidt. Forceer een hard-contrast ring:

```scss
.contrast :focus-visible {
  outline: 3px solid #000 !important;
  outline-offset: 2px;
  box-shadow: 0 0 0 5px #fff !important;
}
```

Dit geeft een dikke zwart-witte combinatie die op elke achtergrond werkt.

## Focus-trap voor modals / mobile nav

Alpine biedt `x-trap`:

```html
<nav x-show="mobileNavOpen"
     x-trap.inert.noscroll="mobileNavOpen"
     @keyup.escape.window="mobileNavOpen = false"
     role="dialog"
     aria-modal="true">
  …
</nav>
```

- `x-trap` — focus blijft binnen dit element zolang `mobileNavOpen` true is
- `.inert` — voegt `inert` attribuut aan andere elementen toe (screenreaders skippen ze, muis-click werkt niet)
- `.noscroll` — voorkomt scroll op `<body>`
- `@keyup.escape.window` — escape sluit overal de modal

Vereist `@alpinejs/focus` plugin:

```js
import focus from '@alpinejs/focus'
Alpine.plugin(focus)
```

## Skip-link i.c.m. focus-target

Anchor links springen niet altijd "focus" — alleen "scroll". Voor sequential reading moet de target focusbaar zijn:

```html
<main id="main-content" tabindex="-1">
```

`tabindex="-1"` = niet in tab-volgorde, wel programmatisch focusbaar.

## Verificatie

1. **Toetsenbord-only**: navigeer de hele pagina met alleen `Tab`, `Shift+Tab`, `Enter`, `Space`, pijltjes. Elke interactie moet bereikbaar zijn.
2. **Focus zichtbaar**: bij elke `Tab` moet je weten waar de focus staat — geen "ontbrekende" elementen.
3. **Geen trap**: kun je áltijd `Escape` indrukken om uit een modal te komen?
4. **Volgorde logisch**: focus volgt visuele/lees-volgorde, geen sprongen kriskras.
