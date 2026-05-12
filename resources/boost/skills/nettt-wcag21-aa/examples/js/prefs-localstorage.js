/**
 * a11y-prefs.js — localStorage implementatie.
 *
 * Exposeert window.a11yPrefs met get(key) / set(key, value).
 * Waarden worden JSON-geserialiseerd (booleans, getallen, objecten OK).
 *
 * Key-prefix `a11y_` voorkomt naam-conflicten met andere localStorage-data.
 */

(function () {
    const PREFIX = 'a11y_';

    window.a11yPrefs = {
        get(key) {
            try {
                const raw = localStorage.getItem(PREFIX + key);
                if (raw === null) {
                    return null;
                }
                return JSON.parse(raw);
            } catch (e) {
                return null;
            }
        },

        set(key, value) {
            try {
                localStorage.setItem(PREFIX + key, JSON.stringify(value));
            } catch (e) {
                // localStorage vol of disabled (private mode) — fail silently
            }
        },

        clear(key) {
            try {
                localStorage.removeItem(PREFIX + key);
            } catch (e) {}
        },
    };
})();
