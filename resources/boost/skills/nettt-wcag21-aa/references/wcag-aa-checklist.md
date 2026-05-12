# WCAG 2.1 AA — handmatige checklist

Run deze door vóórdat je een site als "WCAG 2.1 AA conform" labelt. Geautomatiseerde tools dekken ~30-40% van de criteria; de rest is menselijk werk.

Per criterium: kruis aan ✓ (passed), ✗ (failed), N/A (niet van toepassing).

## 1. Perceivable

### 1.1.1 Non-text Content (A)
- [ ] Alle `<img>` hebben een `alt`-attribuut
- [ ] Decoratieve images: `alt=""` (leeg, niet weglaten)
- [ ] Inhoudelijke images: alt beschrijft de **functie/inhoud** in context
- [ ] Iconen-met-tekst: `aria-hidden="true"` op de icon (de tekst is al toegankelijk)
- [ ] Iconen-zonder-tekst (knoppen): `aria-label` op de knop
- [ ] SVG met tekst: `<title>` element of `aria-label`

### 1.2 Time-based Media (A/AA)
- [ ] Video's hebben ondertitels (1.2.2 AA)
- [ ] Audio-content heeft een transcript (1.2.1 A)
- [ ] Audio-description voor video (1.2.5 AA) — vaak overgeslagen, controleer scope

### 1.3.1 Info and Relationships (A)
- [ ] Koppen gebruiken `<h1>`-`<h6>`, geen `<div class="heading">`
- [ ] Lijsten gebruiken `<ul>`/`<ol>`/`<dl>`
- [ ] Tabellen met `<th>` + `scope="col"`/`"row"` waar nodig
- [ ] Formulieren: elke input heeft een `<label for="…">` of `aria-label`
- [ ] Landmarks: `<header>`, `<nav>`, `<main>`, `<footer>` aanwezig

### 1.3.2 Meaningful Sequence (A)
- [ ] Tab-volgorde volgt visuele lees-volgorde
- [ ] CSS-`order` of `flex-direction: row-reverse` breekt geen logische volgorde

### 1.3.4 Orientation (AA)
- [ ] Site werkt in portrait én landscape (geen `orientation: landscape` lock)

### 1.3.5 Identify Input Purpose (AA)
- [ ] Autofill-inputs hebben `autocomplete="email"` / `name` / `tel` / etc.

### 1.4.1 Use of Color (A)
- [ ] Info wordt **niet alleen** via kleur overgebracht (rood = fout, groen = goed → voeg icoon/tekst toe)
- [ ] Links onderscheiden zich van platte tekst door méér dan alleen kleur (underline of bold)

### 1.4.3 Contrast (Minimum) (AA)
- [ ] Normale tekst ≥ 4.5:1 op achtergrond
- [ ] Grote tekst (≥18pt of ≥14pt bold) ≥ 3:1
- [ ] In contrast-mode: alles ≥ 7:1 (AAA)
- [ ] Tool: `node tools/contrast-check.mjs` + axe DevTools

### 1.4.4 Resize Text (AA)
- [ ] Browser-zoom 200% breekt geen content
- [ ] Geen horizontaal scrollen op desktop bij 200% zoom
- [ ] Geen overlappende text / afgeknipte knoppen

### 1.4.5 Images of Text (AA)
- [ ] Tekst staat als HTML-tekst, niet als image — tenzij essentieel (logo)

### 1.4.10 Reflow (AA)
- [ ] Op 320×256 CSS-pixels (= 400% zoom op 1280px) blijft content leesbaar zonder horizontaal scrollen
- [ ] Test in Chrome DevTools → device mode → 320px breed

### 1.4.11 Non-text Contrast (AA)
- [ ] UI-componenten (knop-borders, form-input-borders, focus-rings) ≥ 3:1 contrast
- [ ] Grafische info-elementen (chart-lijnen, infographic) ≥ 3:1

### 1.4.12 Text Spacing (AA)
- [ ] Bij `line-height: 1.5`, `letter-spacing: 0.12em`, `word-spacing: 0.16em`, paragraph spacing `2em`: geen content-loss
- [ ] Test: paste deze CSS in DevTools en check overflow

### 1.4.13 Content on Hover or Focus (AA)
- [ ] Tooltips zijn **dismissible** (escape sluit)
- [ ] **Hoverable** (muis kan over de tooltip zonder dat hij weggaat)
- [ ] **Persistent** (blijft tot dismissed/wegbewogen)

## 2. Operable

### 2.1.1 Keyboard (A)
- [ ] Hele site bruikbaar met alleen toetsenbord
- [ ] Geen acties die alleen via muis-hover gaan
- [ ] Custom dropdowns/carousels/modals zijn Tab/Enter/Space/Esc/pijltjes-gestuurd

### 2.1.2 No Keyboard Trap (A)
- [ ] Vanuit elk element kun je weg met Tab/Shift-Tab of Escape
- [ ] Modals trapping is OK mits Escape ze sluit

### 2.1.4 Character Key Shortcuts (A)
- [ ] Custom letter-shortcuts kunnen uit, gewijzigd of vereisen modifier-toets

### 2.4.1 Bypass Blocks (A)
- [ ] Skip-to-content link aanwezig
- [ ] Werkt: Tab → Enter → focus op main

### 2.4.2 Page Titled (A)
- [ ] Elke pagina heeft een uniek, beschrijvend `<title>`

### 2.4.3 Focus Order (A)
- [ ] Tab-volgorde is logisch en consistent

### 2.4.4 Link Purpose (In Context) (A)
- [ ] Link-teksten zijn beschrijvend ("Lees meer over X" niet "Lees meer")
- [ ] Of: de context (aria-label, omringende tekst) maakt het duidelijk

### 2.4.5 Multiple Ways (AA)
- [ ] Site heeft minstens 2 manieren om een pagina te vinden: nav + search, sitemap, related links

### 2.4.6 Headings and Labels (AA)
- [ ] Koppen beschrijven de sectie
- [ ] Form-labels beschrijven het veld

### 2.4.7 Focus Visible (AA)
- [ ] Elk focusbaar element heeft een **zichtbare** focus-indicator
- [ ] `outline: none` zonder vervanging = fail

### 2.5.1 Pointer Gestures (A)
- [ ] Multi-touch / drag-gestures hebben een single-pointer alternatief

### 2.5.2 Pointer Cancellation (A)
- [ ] Click triggert op `mouseup` / `pointerup`, niet `mousedown` (zodat je weg kunt slepen om te annuleren)

### 2.5.3 Label in Name (A)
- [ ] Als een knop "Versturen" toont, bevat de accessible name (aria-label) ook het woord "Versturen"

### 2.5.4 Motion Actuation (A)
- [ ] Acties die via apparaatbeweging (shake) gaan, hebben ook een UI-alternatief

## 3. Understandable

### 3.1.1 Language of Page (A)
- [ ] `<html lang="nl">` (of correcte taal)

### 3.1.2 Language of Parts (AA)
- [ ] Stukken in andere taal: `<span lang="en">…</span>`

### 3.2.1 On Focus (A)
- [ ] Focus op een element triggert geen context-verandering (geen nieuwe pagina, geen modal-open zonder click)

### 3.2.2 On Input (A)
- [ ] Wijzigen van een input-waarde triggert geen onverwachte context-verandering (geen auto-submit zonder waarschuwing)

### 3.2.3 Consistent Navigation (AA)
- [ ] Nav op elke pagina staat op dezelfde plek met dezelfde items in dezelfde volgorde

### 3.2.4 Consistent Identification (AA)
- [ ] Components met dezelfde functie hebben dezelfde naam (geen "Verzenden" hier en "Versturen" daar voor dezelfde actie)

### 3.3.1 Error Identification (A)
- [ ] Form-errors duidelijk gemeld, gekoppeld aan het veld

### 3.3.2 Labels or Instructions (A)
- [ ] Elk form-veld heeft een label of instructie

### 3.3.3 Error Suggestion (AA)
- [ ] Bij errors: suggestie hoe op te lossen ("E-mailadres moet een @-teken bevatten")

### 3.3.4 Error Prevention (Legal/Financial) (AA)
- [ ] Bevestiging / review / undo bij belangrijke acties

## 4. Robust

### 4.1.1 Parsing (A) — vervallen in WCAG 2.2
- ~~Valid HTML~~ (nog steeds best-practice, maar geen formele eis meer)

### 4.1.2 Name, Role, Value (A)
- [ ] Custom components hebben juiste ARIA-rol + state
- [ ] Toggles: `aria-pressed`
- [ ] Submenus: `aria-expanded`
- [ ] Iconen-only knoppen: `aria-label`

### 4.1.3 Status Messages (AA)
- [ ] Dynamische statusmeldingen (toast, "X toegevoegd aan winkelwagen") via `aria-live="polite"` of `role="status"`

## Test-tools toegepast

- [ ] axe DevTools — 0 critical issues
- [ ] Lighthouse Accessibility — score ≥ 95
- [ ] Pa11y — geen WCAG2AA errors
- [ ] VoiceOver of NVDA — homepage + 1 form-pagina doorgelopen
- [ ] Toetsenbord-only — homepage + 1 form-pagina doorgelopen
- [ ] Browser-zoom 200% — geen content-loss
- [ ] DevTools mobile 320px — geen horizontaal scrollen
- [ ] `prefers-reduced-motion` emulatie — animaties uit
