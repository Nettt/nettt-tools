// Cookie consent — config for static / vanilla projects.
// Mirror of the Laravel/Statamic PHP-config in JS form.
// Place on every page BEFORE popup.html and gtm-head.html.

window.CC_CONFIG = {
    cookieName: 'cookie_consent',
    cookieDuration: 365,

    // Add or remove categories as needed. The popup auto-renders one toggle per category.
    categories: {
        necessary: {
            required: true,
            order: 1,
            consent_signals: {
                functionality_storage: 'granted',
                security_storage: 'granted',
            },
        },
        statistics: {
            required: false,
            order: 3,
            consent_signals: {
                analytics_storage: 'granted',
                enhanced_analytics_storage: 'granted',
            },
        },
        marketing: {
            required: false,
            order: 4,
            consent_signals: {
                ad_storage: 'granted',
                ad_user_data: 'granted',
                ad_personalization: 'granted',
                personalization_storage: 'granted',
            },
        },
    },

    // Base consent state per locale. '*' = fallback.
    // analytics_storage is denied everywhere: statistics only run after the visitor
    // turns on the statistics category (see config/cookie-consent.php for the reasoning).
    deniedDefaults: {
        '*': {
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied',
            enhanced_analytics_storage: 'denied',
            functionality_storage: 'granted',
            security_storage: 'granted',
            personalization_storage: 'denied',
        },
        de: {
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied',
            enhanced_analytics_storage: 'denied',
            functionality_storage: 'granted',
            security_storage: 'granted',
            personalization_storage: 'denied',
        },
        fr: {
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied',
            enhanced_analytics_storage: 'denied',
            functionality_storage: 'granted',
            security_storage: 'granted',
            personalization_storage: 'denied',
        },
    },

    // Default toggle states per locale (for non-required categories).
    localeDefaults: {
        '*': { necessary: true, statistics: false, marketing: false },
        de: { necessary: true, statistics: false, marketing: false },
        fr: { necessary: true, statistics: false, marketing: false },
    },
};

// Resolve the active locale from <html lang="..">. Falls back to 'nl'.
window.CC_LOCALE = (function () {
    var lang = (document.documentElement.lang || 'nl').toLowerCase();
    return lang.split('-')[0];
})();
