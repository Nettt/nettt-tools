---
name: nettt-wcag21-aa
description: Installeer WCAG 2.1 AA toegankelijkheidstechnieken (contrast-toggle, bigger-font-toggle, skip-link, focus-styles, reduced-motion, ARIA-patronen) in een Statamic/Antlers- of Laravel/Blade-project op basis van Alpine.js. Bevat ook een statische contrast-checker (Node CLI) en een handmatige WCAG 2.1 AA-checklist. Gebruik bij verzoeken zoals "voeg toegankelijkheidsknoppen toe", "WCAG 2.1 AA", "contrast toggle", "lettergrootte aanpassen", "skip-link toevoegen", "a11y audit", "toegankelijkheid verbeteren".
license: MIT
metadata:
  author: Nettt
---

# Nettt WCAG 2.1 AA (Alpine)

Deze skill kopieert beproefde toegankelijkheidstechnieken uit het Nettt-project `dezorggroep` naar een ander Laravel/Blade- of Statamic/Antlers-project. De technieken: contrast-toggle, bigger-font-toggle, skip-link, focus-visible-styles, `prefers-reduced-motion`, en ARIA-patronen op interactieve elementen.

**Belangrijk — eerlijke afbakening:**
- Een skill kan code uitrollen en statisch contrast meten — **niet** een echte WCAG-audit doen.
- Een gerenderde-pagina-audit (axe DevTools / Lighthouse / Pa11y / screenreader) blijft altijd handmatig.
- De skill levert dus twee dingen: uitvoerbare code én een handmatige checklist met test-tools.

## Wanneer activeren

Activeer deze skill wanneer de gebruiker vraagt om:
- Toegankelijkheidsknoppen / a11y-toggle (contrast, lettergrootte) toevoegen
- WCAG 2.1 AA-conformiteit verbeteren
- Een skip-to-content link
- Focus-styles fixen
- Een contrast-ratio te meten of een statische audit op kleurparen

## Workflow

### Fase 0 — Detecteer project-stack

Voer parallel uit:

```bash
# Templating-engine
ls resources/views/*.blade.php 2>/dev/null | head -3
ls resources/views/*.antlers.html 2>/dev/null | head -3

# Tailwind versie + config
cat tailwind.config.{cjs,js,ts,mjs} 2>/dev/null | head -5
grep -l "@theme\|@import .tailwindcss" resources/css/*.{css,scss} 2>/dev/null

# Alpine versie
grep -E '"alpinejs"' package.json 2>/dev/null
```

Bepaal:
- **Templating**: Blade vs Antlers (of beide)
- **Tailwind**: v3 (JS-config) vs v4 (CSS-`@theme`) vs geen
- **Alpine**: geïnstalleerd of niet (in dat geval: meld dat de skill Alpine.js v3+ vereist)

### Fase 1 — Stel scope vast

Vraag de gebruiker welke onderdelen ze willen installeren. Default = alle vier:
- [ ] Contrast-toggle (Tailwind variant + SCSS/CSS overrides + UI-knop)
- [ ] Bigger-font-toggle (CSS-klasse + UI-knop)
- [ ] Skip-to-content link
- [ ] Focus-styles + reduced-motion + ARIA-patronen (referentie + voorbeelden)

Vraag óók:
- **Persistence**: localStorage (default — geen cookie-consent-discussie) of cookies (handig bij SSR/Inertia eerste paint)
- **Brand-kleuren**: lees `tailwind.config.*` of Tailwind v4 `@theme`-blok en map welke kleuren in contrast-mode naar zwart/wit gaan

### Fase 2 — Map brand-kleuren

Lees de Tailwind-config en identificeer brand-kleuren. Vraag de gebruiker voor elke kleur:
- Wat moet `bg-<kleur>` in contrast-mode worden? (meestal `bg-black` of `bg-white`)
- Wat moet `text-<kleur>` worden?
- Borders en strokes idem

Bevestig de mapping voor de gebruiker en run dan **Fase 3 contrast-check** om te valideren dat het resultaat WCAG 1.4.3 AA haalt.

### Fase 3 — Contrast-check (statisch)

Run de meegeleverde checker op de kleurparen:

```bash
node ~/.claude/skills/nettt-wcag21-aa/tools/contrast-check.mjs '#354190' '#ffffff'
```

Of bulk-modus op een Tailwind-config:

```bash
node ~/.claude/skills/nettt-wcag21-aa/tools/contrast-check.mjs --tailwind ./tailwind.config.cjs
```

Rapporteer per paar: ratio, AA-pass (4.5:1 normal, 3:1 large), AAA-pass (7:1 / 4.5:1).

### Fase 4 — Kopieer artefacten

Kopieer uit `examples/` naar het doelproject. Concreet:

| Bron | Doelproject (Blade/Laravel) | Doelproject (Antlers/Statamic) |
|---|---|---|
| `examples/alpine/alpine-store.js` | `resources/js/a11y.js` | `resources/js/a11y.js` |
| `examples/js/prefs-localstorage.js` (of cookies-variant) | `resources/js/a11y-prefs.js` | idem |
| `examples/css/_contrast.scss` | `resources/css/components/_contrast.scss` | idem |
| `examples/css/_font-scaling.scss` | `resources/css/components/_font-scaling.scss` | idem |
| `examples/css/_focus.scss` | `resources/css/components/_focus.scss` | idem |
| `examples/css/_skip-link.scss` | `resources/css/components/_skip-link.scss` | idem |
| `examples/tailwind/contrast-variant.cjs` | merge in `tailwind.config.cjs` plugins-array | idem |
| `examples/blade/layout-snippet.blade.php.stub` | merge in `resources/views/layouts/app.blade.php` | n.v.t. |
| `examples/blade/accessibility-toggles.blade.php.stub` | `resources/views/components/a11y-toggles.blade.php` | n.v.t. |
| `examples/antlers/layout-snippet.antlers.html` | n.v.t. | merge in `resources/views/layout.antlers.html` |
| `examples/antlers/accessibility-toggles.antlers.html` | n.v.t. | `resources/views/partials/a11y-toggles.antlers.html` |

Pas tijdens kopiëren placeholders aan:
- `BRAND_PRIMARY`, `BRAND_SECONDARY`, etc. → echte kleurnamen uit Tailwind-config
- Strings (`a11y.contrast_on`, `a11y.bigger_font`) → bestaande translation-keys of inline NL/EN

Importeer JS in de site-entry (`resources/js/app.js` of `resources/js/site.js`):

```js
import './a11y-prefs.js';
import './a11y.js';
```

Importeer SCSS in de site-entry (`resources/css/site.scss` of `app.css`):

```scss
@import 'components/contrast';
@import 'components/font-scaling';
@import 'components/focus';
@import 'components/skip-link';
```

### Fase 5 — Build + handmatige verificatie

```bash
npm run build
# of npm run dev voor live preview
```

**Print daarna `references/wcag-aa-checklist.md`** en wijs erop dat:
1. Een echte WCAG-audit pas compleet is met axe DevTools / Lighthouse + screenreader-test.
2. Het project nu een **basis-fundament** heeft, niet een **conformiteitsverklaring**.

## Naslag

- `references/overview.md` — Scope, beperkingen, WCAG-mapping
- `references/alpine-state.md` — Inline `x-data` vs `Alpine.store`, `x-cloak`
- `references/color-contrast.md` — Tailwind variant + SCSS-strategieën
- `references/font-scaling.md` — `bigger_font` CSS + relatie tot browser-zoom
- `references/persistence.md` — Cookies vs localStorage, AVG-context
- `references/skip-link.md` — Skip-to-content-patroon
- `references/focus-management.md` — `focus-visible`, `x-trap`, escape-key
- `references/aria-patterns.md` — `aria-pressed`, `aria-expanded`, `aria-label`
- `references/reduced-motion.md` — `motion-safe:`, `@media`
- `references/contrast-testing.md` — Hoe contrast testen (statisch + axe/Lighthouse/Pa11y)
- `references/wcag-aa-checklist.md` — Handmatige checklist per WCAG-criterium

## Kritische punten t.o.v. dezorggroep-bron

Deze skill verbetert vier dingen ten opzichte van de oorspronkelijke implementatie:

1. **`<button>` i.p.v. `<a href="#">`** voor toggles — semantisch correct, geen URL-fragment in history.
2. **`aria-pressed`** op de toggle-knoppen — screenreaders kondigen de status aan.
3. **localStorage default** — geen cookie-consent-vraagstuk voor een puur functionele voorkeur.
4. **JSON-parse** van opgeslagen waarden — voorkomt string-vergelijking-bugs (`'false' == true` is een klassieker).

De skill **biedt** wél het oorspronkelijke patroon (`<a>`, cookies, string-compare) als alternatief voor 1-op-1 migratie.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
