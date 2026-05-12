# Overview & WCAG-mapping

Wat deze skill installeert en welke WCAG 2.1 AA-criteria daarmee (deels) worden afgedekt.

## Geïnstalleerde technieken

| Techniek | WCAG-criterium | Niveau |
|---|---|---|
| Contrast-toggle | 1.4.3 Contrast (Minimum) | AA |
| Contrast-toggle (high-contrast modus) | 1.4.6 Contrast (Enhanced) | AAA |
| Bigger-font-toggle | 1.4.4 Resize Text | AA |
| Skip-to-content link | 2.4.1 Bypass Blocks | A |
| `focus-visible` ring | 2.4.7 Focus Visible | AA |
| `aria-pressed` op toggles | 4.1.2 Name, Role, Value | A |
| `aria-expanded` op nav-submenu's | 4.1.2 Name, Role, Value | A |
| `motion-safe:` / `prefers-reduced-motion` | 2.3.3 Animation from Interactions | AAA |
| `x-trap` op modale nav | 2.4.3 Focus Order | A |
| Escape-key sluit menus | 2.1.2 No Keyboard Trap | A |

## Wat de skill NIET dekt

Voor volledige WCAG 2.1 AA-conformiteit is per pagina-handmatig werk nodig:

- **1.1.1 Non-text Content** — alt-teksten moeten contextueel zijn, niet alleen aanwezig
- **1.3.1 Info and Relationships** — semantische HTML, koppenhiërarchie
- **1.4.10 Reflow** — content blijft leesbaar bij 320px breed
- **1.4.11 Non-text Contrast** — UI-componenten (knoppen, form-velden, focus-indicatoren) minstens 3:1
- **1.4.12 Text Spacing** — geen content-loss bij verhoogde regel-/letterspatiëring
- **1.4.13 Content on Hover or Focus** — tooltips dismissible/hoverable/persistent
- **2.4.4 Link Purpose (In Context)** — link-teksten beschrijven hun doel
- **2.4.6 Headings and Labels** — beschrijvende koppen en labels
- **2.5.5 Target Size** — interactieve elementen minstens 44×44 CSS-pixels (24×24 voor 2.1, 44 voor 2.2)
- **3.1.1/3.1.2 Language of Page/Parts** — `lang`-attribuut correct
- **3.2.3/3.2.4 Consistent Navigation/Identification** — review per site
- **3.3.1/3.3.3 Error Identification & Suggestion** — formulieren
- **3.3.2 Labels or Instructions** — formulieren

→ Run **axe DevTools**, **Lighthouse**, of **Pa11y** voor de gerenderde audit en doe minimaal één screenreader-test (VoiceOver of NVDA).

## Architectuur in één blik

```
┌──────────────────────────────────────────────────────────┐
│ <html class="contrast bigger_font" lang="nl">            │  ← classes door Alpine store
│                                                          │
│   ├── <a class="skip-link" href="#main">…</a>            │  ← Skip-to-content
│   │                                                      │
│   ├── <header>                                           │
│   │     <button aria-pressed="false">Contrast</button>   │  ← Toggle UI
│   │     <button aria-pressed="false">Bigger font</button>│
│   │                                                      │
│   └── <main id="main">…</main>                           │
└──────────────────────────────────────────────────────────┘
        │
        ▼
┌──────────────────────────────────────────────────────────┐
│ Alpine.store('a11y') ─── prefs (localStorage of cookie)  │
│   contrast  : bool   ──► html.classList ['contrast']     │
│   bigger_font: bool  ──► html.classList ['bigger_font']  │
└──────────────────────────────────────────────────────────┘
        │
        ▼
┌──────────────────────────────────────────────────────────┐
│ CSS                                                      │
│   .contrast.contrast .bg-BRAND { @apply bg-black; }      │  ← Tailwind variant
│   .bigger_font { font-size: 1.25rem; }                   │
└──────────────────────────────────────────────────────────┘
```
