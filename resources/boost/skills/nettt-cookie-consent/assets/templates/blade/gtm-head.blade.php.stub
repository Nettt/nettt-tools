{{--
    Google Tag Manager + Consent Mode v2 init.
    Plaats in <head>, vóór andere tracking-scripts.

    Geef het GTM-id mee als prop:
        <x-cookie-consent.gtm-head :gtm-id="config('services.gtm.id')" />

    Als gtm-id leeg is, wordt er niets geladen.
--}}
@props(['gtmId' => null])

@php
    $locale = app()->getLocale();
    $deniedDefaultsAll = config('cookie-consent.denied_defaults', []);
    $deniedDefaults = $deniedDefaultsAll[$locale] ?? $deniedDefaultsAll['*'] ?? [];
    $categories = config('cookie-consent.categories', []);
    $cookieName = config('cookie-consent.cookie_name', 'cookie_consent') . '_' . $locale;
@endphp

@if ($gtmId)
    <script>
        // Google Consent Mode v2 — set denied defaults BEFORE GTM loads
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        var __ccDenied = @json($deniedDefaults);
        var __ccCategories = @json($categories);
        var __ccCookieName = @json($cookieName);
        gtag('consent', 'default', __ccDenied);
        gtag('set', 'ads_data_redaction', true);

        // Restore saved consent immediately (before GTM fires tags)
        (function() {
            var match = document.cookie.match(new RegExp(__ccCookieName + '=([^;]+)'));
            if (!match) return;
            try {
                var consent = JSON.parse(decodeURIComponent(match[1]));
                if (!consent.categories) return;
                var signals = Object.assign({}, __ccDenied);
                for (var key in consent.categories) {
                    if (consent.categories[key] && __ccCategories[key]) {
                        var catSignals = __ccCategories[key].consent_signals || {};
                        for (var signal in catSignals) {
                            signals[signal] = catSignals[signal];
                        }
                    }
                }
                gtag('consent', 'update', signals);
                gtag('set', 'ads_data_redaction', signals.ad_storage !== 'granted');
            } catch (e) {}
        })();
    </script>
    <script>
        (function(w, d, s, l, i) {
            w[l] = w[l] || [];
            w[l].push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
            var f = d.getElementsByTagName(s)[0],
                j = d.createElement(s),
                dl = l != 'dataLayer' ? '&l=' + l : '';
            j.async = true;
            j.src = 'https://www.googletagmanager.com/gtm.js?id=' + i + dl;
            f.parentNode.insertBefore(j, f);
        })(window, document, 'script', 'dataLayer', @json($gtmId));
    </script>
@endif
