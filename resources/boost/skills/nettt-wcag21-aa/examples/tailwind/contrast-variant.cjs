/**
 * Tailwind v3 plugin: voegt `contrast:` variant toe.
 *
 * Gebruik:
 *   const plugin = require('tailwindcss/plugin');
 *   // ... in module.exports.plugins:
 *   plugins: [
 *     plugin(function ({ addVariant }) {
 *       addVariant('contrast', '.contrast.contrast &');
 *     }),
 *   ],
 *
 * Daarna kun je in HTML: `bg-blue-500 contrast:bg-black` schrijven.
 *
 * De dubbele `.contrast.contrast` verhoogt specificity zodat standaard
 * Tailwind utilities zonder !important overrulet worden.
 *
 * ─── Tailwind v4 alternatief ───
 *
 * In je `app.css`:
 *
 *   @import 'tailwindcss';
 *   @variant contrast (.contrast.contrast &);
 *
 * Geen plugin nodig.
 */

const plugin = require('tailwindcss/plugin');

module.exports = plugin(function ({ addVariant }) {
    addVariant('contrast', '.contrast.contrast &');
});
