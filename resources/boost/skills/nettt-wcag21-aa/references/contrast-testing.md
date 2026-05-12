# Contrast testen — statisch en live

## WCAG 1.4.3 — drempelwaardes

- **Normale tekst**: ≥ 4.5:1 (AA), ≥ 7:1 (AAA)
- **Grote tekst**: ≥ 3:1 (AA), ≥ 4.5:1 (AAA)
  - "Grote tekst" = ≥ 18pt (24px) regulier OF ≥ 14pt (18.66px) bold
- **UI-componenten en grafische objecten** (WCAG 1.4.11): ≥ 3:1

Disabled-state elementen zijn vrijgesteld, maar dat is een vrijbrief om luie UI te maken — vermijd het.

## Statische audit — `tools/contrast-check.mjs`

### Single pair

```bash
node ~/.claude/skills/nettt-wcag21-aa/tools/contrast-check.mjs '#354190' '#ffffff'
```

Output:

```
Foreground : #354190
Background : #ffffff
Ratio      : 7.49:1
  AA normal : ✓ pass (≥ 4.5)
  AA large  : ✓ pass (≥ 3)
  AAA normal: ✓ pass (≥ 7)
  AAA large : ✓ pass (≥ 4.5)
```

### Bulk via Tailwind-config

```bash
node ~/.claude/skills/nettt-wcag21-aa/tools/contrast-check.mjs --tailwind ./tailwind.config.cjs
```

Output: matrix van alle `theme.extend.colors` paren met ratios, met fail-rijen rood-gemarkeerd.

### Bulk via JSON

```bash
node ~/.claude/skills/nettt-wcag21-aa/tools/contrast-check.mjs --pairs '[
  {"fg":"#fff","bg":"#354190","label":"white on brand-primary"},
  {"fg":"#000","bg":"#f7a602","label":"black on brand-yellow"}
]'
```

## Live audit — gerenderde pagina

Statische audit dekt **kleurparen**, niet **hoe ze gebruikt worden**. Voor de echte audit:

### axe DevTools (Chrome / Firefox extensie)

- Installeer axe DevTools.
- Open DevTools → axe-tab → "Scan ALL of my page".
- Resultaten gegroepeerd op WCAG-niveau.
- Klik op een issue → axe highlight het element + geeft fix-suggestie.

**Het meest pragmatische tooltje** voor dagelijks gebruik.

### Lighthouse (in Chrome DevTools)

- DevTools → Lighthouse → Accessibility → Analyze.
- Output: score 0–100 + categoriseerde issues.
- Minder grondig dan axe, maar geeft snelle overall-score.

### Pa11y (CLI / CI)

```bash
npx pa11y https://yoursite.test --standard WCAG2AA
```

Standaard ondersteund door CI-pipelines. Loopt headless Chrome, output JSON/CSV.

```bash
npx pa11y-ci --config .pa11yci.json
```

Met `.pa11yci.json`:

```json
{
  "urls": [
    "http://localhost/",
    "http://localhost/contact",
    "http://localhost/blog"
  ],
  "defaults": {
    "standard": "WCAG2AA"
  }
}
```

### WAVE (browser extensie / web)

- `wave.webaim.org` of installeer de extensie.
- Visueel: overlays op de pagina, iconen bij elke issue.
- Goed voor visuele communicatie ("toon de PM waarom we dit moeten fixen").

### Screenreader-test

**Verplicht** voor echte conformiteit. Niet één tool detecteert "onbegrijpelijke voorlezing".

- **macOS**: VoiceOver, `Cmd+F5`. Tutorial: VO+Cmd+F8.
- **Windows**: NVDA (gratis), `Insert+N`.
- **iOS**: VoiceOver, drievoudige Home/zijknop.
- **Android**: TalkBack.

Test minstens:
- Tab-volgorde voorlezen
- Form-velden met labels
- Headings-navigatie (`H` toets in NVDA / `VO+Cmd+H` in VoiceOver)
- Landmark-navigatie (`D` in NVDA)
- Dynamische content (modals, toast, error-meldingen)

## CI-integratie (optioneel)

`.github/workflows/a11y.yml`:

```yaml
name: a11y
on: [pull_request]
jobs:
  pa11y:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: actions/setup-node@v4
      - run: npm ci
      - run: npm run build
      - run: npx pa11y-ci --sitemap https://staging.example.com/sitemap.xml
```

## Wat NIET door tools wordt afgevangen

- Of een alt-tekst **inhoudelijk klopt**
- Of een formulier-foutmelding **begrijpelijk** is voor een niet-technisch gebruiker
- Of de tab-volgorde **logisch aanvoelt**
- Of een knop "Lees meer" voldoende context heeft (1.4 lezen-1 begrijpen vs 1.4 lezen-2 raden)

→ Daarom is een handmatige checklist (`wcag-aa-checklist.md`) noodzakelijk.
