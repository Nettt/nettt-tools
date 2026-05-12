# Font scaling — `bigger_font` toggle

## Het patroon

Eén class op `<html>` verhoogt de root-`font-size`, alle relatieve units (rem/em) volgen mee:

```scss
.bigger_font,
.bigger_font body {
  font-size: 1.25rem; /* 16px → 20px = +25% */
}
```

De dubbele selector dekt zowel het geval waarin `body` een eigen `font-size` heeft (overrulet `html`) als het geval waarin het van `html` cascaded.

## Relatie tot WCAG 1.4.4 (Resize Text)

WCAG 1.4.4 eist dat tekst tot **200% kan vergroten zonder verlies van inhoud of functie**. Die 200% wordt vrijwel altijd al gehaald door **browser-zoom** (`Ctrl/Cmd +`) — een toggle is daarvoor strikt niet nodig.

**Waarom dan toch een toggle?**

- Veel oudere gebruikers kennen browser-zoom niet of vergeten het per site.
- Een zichtbare knop in de UI is een laagdrempelig signaal: "deze site denkt aan jou."
- Het is een UX-feature bovenop technische conformiteit, niet een vervanger ervan.

**Wat de toggle níet vervangt:**

- De pagina moet sowieso 200% browser-zoom aankunnen — test dit met `Ctrl/Cmd +` en bekijk overflow, geknipte content, overlapping.
- WCAG 1.4.10 Reflow: content blijft leesbaar zonder horizontaal scrollen op 320×256 CSS-pixels (= 400% zoom op 1280×1024).
- WCAG 1.4.12 Text Spacing: geen content-loss bij `line-height: 1.5`, `letter-spacing: 0.12em`, `word-spacing: 0.16em`, `paragraph spacing: 2em`.

## Waarom niet `font-size: 200%`?

`1.25rem` = +25%. Dat klinkt zuinig, maar:

- +50% breekt veel layouts (buttons wrappen, kaartjes worden te hoog).
- Stapeling met browser-zoom werkt: toggle 1.25× + browser-zoom 1.5× = effectief 1.875×.
- Voor wie meer nodig heeft is browser-zoom de juiste tool.

Wil je twee niveaus aanbieden? Voeg dan `.bigger_font_xl` toe:

```scss
.bigger_font     { font-size: 1.125rem; } /* +12.5% */
.bigger_font_xl  { font-size: 1.25rem; }  /* +25%   */
```

En cycle in Alpine:

```js
nextFontSize() {
  const order = [null, 'bigger_font', 'bigger_font_xl'];
  const idx = order.indexOf(this.font);
  this.font = order[(idx + 1) % order.length];
}
```

## Anti-pattern — lock op `<header>` / `<footer>`

In de bron (`dezorggroep`) staat:

```css
header { font-size: 16px; }
footer { font-size: 16px; }
```

Dit voorkomt dat de bigger-font de navigatie en footer raakt. Begrijpelijk vanuit design (layout blijft stabiel), **maar WCAG-zwak**: een gebruiker die het visueel-vergroot-comfort wil, krijgt dat niet in de plek waar hij waarschijnlijk eerst kijkt — de navigatie.

**Aanbeveling**: laat de bigger-font cascaderen, en test of de navigatie het overleeft (FlexBox/Grid met `min-w-0` en `flex-wrap`). Lock alleen elementen waar overflow écht kapot zou gaan.

## Iconen mee schalen

Als knoppen/iconen `em`-gebaseerde groottes hebben, schalen ze automatisch mee:

```html
<svg class="w-[1em] h-[1em]" …>
```

Pixel-vaste iconen (`w-5 h-5`) blijven gelijk — wat soms gewenst is (UI-iconen) en soms niet (inline tekst-iconen). Maak een bewuste keuze per icon.
