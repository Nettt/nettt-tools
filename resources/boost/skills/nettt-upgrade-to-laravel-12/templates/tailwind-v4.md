# Tailwind CSS v4 Migration Guide

## Belangrijke Wijzigingen

Tailwind CSS v4 introduceert significante wijzigingen in configuratie en syntaxis.

## 1. Installatie

```bash
# Verwijder oude versie
npm uninstall tailwindcss postcss autoprefixer

# Installeer v4
npm install tailwindcss@^4.0
```

## 2. Configuratie Wijzigingen

### Oude Aanpak (tailwind.config.js)

```javascript
// tailwind.config.js - VEROUDERD in v4
module.exports = {
  content: ['./resources/**/*.blade.php', './resources/**/*.js'],
  theme: {
    extend: {
      colors: {
        primary: '#1a56db',
      },
    },
  },
  plugins: [],
}
```

### Nieuwe Aanpak (CSS-first)

Tailwind v4 gebruikt een CSS-first configuratie:

```css
/* resources/css/app.css */
@import "tailwindcss";

@theme {
  /* Colors */
  --color-primary: #1a56db;
  --color-primary-dark: #1e40af;

  /* Fonts */
  --font-family-sans: 'Inter', sans-serif;

  /* Spacing */
  --spacing-18: 4.5rem;
}
```

## 3. PostCSS Configuratie

```javascript
// postcss.config.js
export default {
  plugins: {
    tailwindcss: {},
  },
}
```

**Opmerking:** `autoprefixer` is niet meer nodig - Tailwind v4 doet dit automatisch.

## 4. Vite Configuratie

```javascript
// vite.config.js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from 'tailwindcss';

export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.js'],
      refresh: true,
    }),
  ],
  css: {
    postcss: {
      plugins: [tailwindcss()],
    },
  },
});
```

## 5. Content Detection

Tailwind v4 detecteert automatisch content bestanden. Handmatige `content` configuratie is meestal niet meer nodig.

Als je wel specifieke paden moet toevoegen:

```css
@import "tailwindcss";

@source "../views/**/*.blade.php";
@source "../js/**/*.vue";
```

## 6. Plugins Migratie

### Officiële Plugins

De meeste officiële plugins zijn nu ingebouwd:

- `@tailwindcss/forms` - Ingebouwd
- `@tailwindcss/typography` - Ingebouwd
- `@tailwindcss/aspect-ratio` - Ingebouwd (native CSS)
- `@tailwindcss/container-queries` - Ingebouwd

### Plugin Syntaxis

```css
@import "tailwindcss";

/* Typography plugin (nu ingebouwd) */
@plugin "@tailwindcss/typography";
```

## 7. Breaking Changes in Classes

### Container

```html
<!-- Oude aanpak -->
<div class="container mx-auto">

<!-- Nieuwe aanpak (container is nu responsive by default) -->
<div class="container">
```

### Arbitrary Values

```html
<!-- Oude syntaxis werkt nog -->
<div class="w-[200px]">

<!-- Nieuwe CSS variables syntaxis -->
<div class="w-(--custom-width)">
```

### Dark Mode

```css
/* CSS-based dark mode configuratie */
@import "tailwindcss";

@variant dark (&:where(.dark, .dark *));
```

## 8. Migratie Checklist

- [ ] Update `package.json` dependencies
- [ ] Verwijder `tailwind.config.js` (of migreer naar CSS)
- [ ] Update `postcss.config.js`
- [ ] Update `vite.config.js`
- [ ] Migreer custom colors naar CSS `@theme`
- [ ] Verwijder onnodige plugins
- [ ] Test alle pagina's op styling issues
- [ ] Rebuild assets: `npm run build`

## 9. Veelvoorkomende Issues

### Issue: Classes werken niet

**Oorzaak:** Content detection mist bestanden
**Oplossing:** Voeg `@source` directives toe

### Issue: Custom colors niet beschikbaar

**Oorzaak:** Niet gemigreerd naar `@theme`
**Oplossing:** Verplaats van config.js naar CSS

### Issue: Dark mode werkt niet

**Oorzaak:** Dark mode configuratie mist
**Oplossing:** Voeg `@variant dark` toe

## 10. Rollback

Als migratie faalt:

```bash
npm uninstall tailwindcss
npm install tailwindcss@^3.0 postcss autoprefixer
# Herstel oude config bestanden van git
git checkout -- tailwind.config.js postcss.config.js
```
