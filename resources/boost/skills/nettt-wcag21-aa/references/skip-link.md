# Skip-to-content link (WCAG 2.4.1 Bypass Blocks)

Een korte link bovenaan de pagina die toetsenbordgebruikers (en screenreaders met sequential reading) toestaat de navigatie over te slaan en direct naar de hoofdcontent te springen.

## HTML

```html
<body>
  <a href="#main-content" class="skip-link">Ga naar hoofdonderdeel</a>

  <header>…</header>
  <main id="main-content" tabindex="-1">…</main>
  <footer>…</footer>
</body>
```

Waarom `tabindex="-1"` op `<main>`? In oudere browsers (en sommige screenreaders) springt de focus niet automatisch naar het anchor-target — `tabindex="-1"` maakt het programmatisch focusbaar zonder het in de Tab-volgorde te zetten.

## CSS — off-screen, focusbaar zichtbaar

```scss
.skip-link {
  position: absolute;
  left: -9999px;
  top: 0;
  z-index: 1000;
  padding: 1rem 1.5rem;
  background: #000;
  color: #fff;
  text-decoration: underline;

  &:focus {
    left: 0; /* maakt zichtbaar zonder layout te breken */
  }
}
```

**Waarom niet `display: none`?** Dan slaat de tab-volgorde hem helemaal over. `display: none` of `visibility: hidden` halen elementen uit de toetsenbord-flow — precies wat we niet willen.

**Waarom `left: -9999px` en niet `clip-path` / `sr-only`?** Beide werken; `left: -9999px` is iets explicieter en wordt door alle browsers consistent ondersteund. Tailwind's `sr-only`-klasse werkt ook:

```html
<a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-0 focus:top-0 focus:z-50 focus:bg-black focus:text-white focus:px-4 focus:py-2">
  Ga naar hoofdonderdeel
</a>
```

## Het oorspronkelijke dezorggroep-patroon

```html
<a class="left-[-99999px] focus:left-0 absolute focus:static" tabindex="0" href="#main-content">
  Ga naar hoofdonderdeel
</a>
```

**Wat valt op?**
- `tabindex="0"` is overbodig — `<a href="…">` is al focusbaar.
- `focus:static` zorgt dat-ie bij focus normaal in de flow gaat staan (niet absoluut), wat de header naar beneden duwt. Dat is een keuze: óf de link zweeft over de content (`focus:left-0` zonder `focus:static`), óf duwt de layout (`focus:static`). Beide zijn legitiem.

## Meerdere skip-links?

Voor sites met complexe layouts kun je extra skip-links toevoegen:

```html
<a href="#main-content" class="skip-link">Hoofdcontent</a>
<a href="#main-nav" class="skip-link">Hoofdmenu</a>
<a href="#site-search" class="skip-link">Zoeken</a>
<a href="#site-footer" class="skip-link">Footer</a>
```

Tonen ze allemaal bij focus — vermijd dat ze elkaar overlappen door `top` te incrementeren of een container te gebruiken.

## Verificatie

1. Open de site in browser, focus weg uit form-velden.
2. Druk `Tab` één keer.
3. De skip-link moet **zichtbaar** worden (links bovenaan of waar je hem positioneerde).
4. Druk `Enter`.
5. Focus springt naar `<main>` — daaropvolgende `Tab` gaat naar de eerste link/knop in main.
