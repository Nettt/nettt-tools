# `prefers-reduced-motion` (WCAG 2.3.3)

Sommige gebruikers (vestibulaire stoornissen, neurodivergent) krijgen migraine of misselijkheid van animaties. macOS, iOS, Windows en Android hebben een OS-instelling voor "reduce motion" — respecteer die.

## Pure CSS

```scss
@media (prefers-reduced-motion: reduce) {
  *,
  *::before,
  *::after {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
    scroll-behavior: auto !important;
  }
}
```

De blanket-overschrijving werkt maar is bot. Verfijnder:

```scss
.fade-in {
  transition: opacity 0.3s ease;
}

@media (prefers-reduced-motion: reduce) {
  .fade-in {
    transition: none;
  }
}
```

## Tailwind — `motion-safe:` en `motion-reduce:`

```html
<div class="motion-safe:transition-transform motion-safe:duration-300">
  Alleen animeren als de gebruiker beweging accepteert.
</div>

<div class="animate-spin motion-reduce:animate-none">
  Standaard spin, maar uit bij reduce.
</div>
```

**Beste default**: `motion-safe:` voor *opt-in* animaties — geen animatie tenzij de gebruiker beweging accepteert. Veiliger dan `motion-reduce:` (opt-out).

## JS-detectie

Voor JS-gestuurde animaties (Lottie, GSAP, scroll-triggered):

```js
const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (!prefersReduced) {
  animation.play();
}

// Reactief op verandering:
window.matchMedia('(prefers-reduced-motion: reduce)').addEventListener('change', (e) => {
  if (e.matches) animation.pause();
});
```

## In Alpine

```html
<div x-data="{ reduceMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches }"
     :class="reduceMotion ? '' : 'transition-all duration-500'">
  …
</div>
```

Of als Alpine.store voor globaal gebruik:

```js
Alpine.store('motion', {
  reduce: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
});
```

## Wat NIET aan te raden

- **In-page toggle voor reduced motion**: respecteer de OS-instelling. Een eigen toggle is een tweede source-of-truth — verwarrend. Tenzij je het expliciet als override-bovenop-OS maakt en duidelijk labelt.
- **Animaties die "even doorgaan"**: 0.5s duration met `prefers-reduced-motion` is nog steeds 0.5s misselijkheid. Echt uitzetten.

## Wat WEL nuttig is

- `scroll-behavior: auto` in plaats van `smooth` (al gedekt in de CSS-snippet hierboven).
- Carousels op `auto-rotate` aanpassen naar handmatig.
- Parallax-effecten compleet uit.
- "Pop-in" entrances naar static reveal.

## Verificatie

- **macOS**: System Settings → Accessibility → Display → Reduce motion.
- **iOS**: Settings → Accessibility → Motion → Reduce Motion.
- **Windows**: Settings → Accessibility → Visual effects → Animation effects.
- **DevTools**: Chrome → ⋮ → More tools → Rendering → Emulate CSS media feature `prefers-reduced-motion: reduce`.

Toggle aan, refresh, controleer of pagina nog steeds bruikbaar is zonder bewegingsmotoriek.
