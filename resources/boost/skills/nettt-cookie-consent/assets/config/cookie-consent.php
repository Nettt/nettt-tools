<?php

return [
    'cookie_name' => 'cookie_consent',
    'cookie_duration' => 365,

    // Categories are dynamic — add or remove as needed.
    // The popup automatically renders a toggle per category.
    // Each category has:
    //   - required: true = always on, toggle is locked
    //   - order: display order in the popup (lower = higher)
    //   - consent_signals: Google Consent Mode v2 signals granted on acceptance
    'categories' => [
        'necessary' => [
            'required' => true,
            'order' => 1,
            'consent_signals' => [
                'functionality_storage' => 'granted',
                'security_storage' => 'granted',
            ],
        ],
        'statistics' => [
            'required' => false,
            'order' => 3,
            'consent_signals' => [
                'analytics_storage' => 'granted',
                'enhanced_analytics_storage' => 'granted',
            ],
        ],
        'marketing' => [
            'required' => false,
            'order' => 4,
            'consent_signals' => [
                'ad_storage' => 'granted',
                'ad_user_data' => 'granted',
                'ad_personalization' => 'granted',
                'personalization_storage' => 'granted',
            ],
        ],
    ],

    // Base consent state per locale — all signals NOT granted by a category default to denied.
    // '*' = fallback for locales not explicitly configured.
    //
    // analytics_storage is 'denied' everywhere: statistics only run after the visitor turns on
    // the statistics category. The Dutch exemption for analytics cookies only covers a strictly
    // privacy-friendly setup (no data sharing, no link to Google Ads or other services), which a
    // standard GA4 install linked to Ads does not meet. Refusing must also actually refuse.
    'denied_defaults' => [
        '*' => [
            'ad_storage' => 'denied',
            'ad_user_data' => 'denied',
            'ad_personalization' => 'denied',
            'analytics_storage' => 'denied',
            'enhanced_analytics_storage' => 'denied',
            'functionality_storage' => 'granted',
            'security_storage' => 'granted',
            'personalization_storage' => 'denied',
        ],
        'de' => [
            'ad_storage' => 'denied',
            'ad_user_data' => 'denied',
            'ad_personalization' => 'denied',
            'analytics_storage' => 'denied',
            'enhanced_analytics_storage' => 'denied',
            'functionality_storage' => 'granted',
            'security_storage' => 'granted',
            'personalization_storage' => 'denied',
        ],
        'fr' => [
            'ad_storage' => 'denied',
            'ad_user_data' => 'denied',
            'ad_personalization' => 'denied',
            'analytics_storage' => 'denied',
            'enhanced_analytics_storage' => 'denied',
            'functionality_storage' => 'granted',
            'security_storage' => 'granted',
            'personalization_storage' => 'denied',
        ],
    ],

    // Per-locale default toggle states for non-required categories.
    // Categories not listed here default to off.
    // '*' = fallback for locales not explicitly configured.
    'locale_defaults' => [
        '*' => [
            'necessary' => true,
            'statistics' => false,
            'marketing' => false,
        ],
        'de' => [
            'necessary' => true,
            'statistics' => false,
            'marketing' => false,
        ],
        'fr' => [
            'necessary' => true,
            'statistics' => false,
            'marketing' => false,
        ],
    ],
];
