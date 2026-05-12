/**
 * a11y-prefs.js — cookies implementatie.
 *
 * Exposeert window.a11yPrefs met get(key) / set(key, value),
 * en daarnaast window.setCookie / window.getCookie als globale helpers
 * (handig voor inline x-data patronen).
 *
 * Waarden worden JSON-geserialiseerd. Cookies hebben 365 dagen TTL.
 */

(function () {
    const PREFIX = 'a11y_';
    const DAYS = 365;

    window.setCookie = function (name, value, days) {
        let expires = '';
        if (days) {
            const date = new Date();
            date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
            expires = '; expires=' + date.toUTCString();
        }
        const safe = encodeURIComponent(String(value));
        document.cookie = name + '=' + safe + expires + '; path=/; SameSite=Lax';
    };

    window.getCookie = function (name) {
        const nameEQ = name + '=';
        const parts = document.cookie.split(';');
        for (let i = 0; i < parts.length; i++) {
            let c = parts[i];
            while (c.charAt(0) === ' ') {
                c = c.substring(1, c.length);
            }
            if (c.indexOf(nameEQ) === 0) {
                return decodeURIComponent(c.substring(nameEQ.length, c.length));
            }
        }
        return null;
    };

    window.a11yPrefs = {
        get(key) {
            const raw = window.getCookie(PREFIX + key);
            if (raw === null) {
                return null;
            }
            try {
                return JSON.parse(raw);
            } catch (e) {
                // Backwards compat: oude cookies opgeslagen als 'true'/'false' strings
                if (raw === 'true') return true;
                if (raw === 'false') return false;
                return raw;
            }
        },

        set(key, value) {
            window.setCookie(PREFIX + key, JSON.stringify(value), DAYS);
        },

        clear(key) {
            window.setCookie(PREFIX + key, '', -1);
        },
    };
})();
