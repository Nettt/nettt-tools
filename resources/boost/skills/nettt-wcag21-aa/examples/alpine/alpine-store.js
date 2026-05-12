/**
 * Alpine.store('a11y') — globale toegankelijkheidsstate.
 *
 * Vereist: `window.a11yPrefs` (uit prefs-localstorage.js OF prefs-cookies.js).
 *
 * Importeer ná Alpine maar VOOR Alpine.start() in je entry-script:
 *
 *   import './a11y-prefs.js';   // moet eerst — exposeert window.a11yPrefs
 *   import './a11y.js';         // dit bestand
 *   Alpine.start();
 *
 * Of als losse <script> tag: zet a11y-prefs.js boven a11y.js.
 */

document.addEventListener('alpine:init', () => {
    Alpine.store('a11y', {
        contrast: false,
        bigger_font: false,

        init() {
            this.contrast = window.a11yPrefs.get('contrast') === true;
            this.bigger_font = window.a11yPrefs.get('bigger_font') === true;
            this.apply();
        },

        toggle(key) {
            this[key] = !this[key];
            window.a11yPrefs.set(key, this[key]);
            this.apply();
        },

        apply() {
            const html = document.documentElement;
            html.classList.toggle('contrast', this.contrast);
            html.classList.toggle('bigger_font', this.bigger_font);
        },
    });
});
