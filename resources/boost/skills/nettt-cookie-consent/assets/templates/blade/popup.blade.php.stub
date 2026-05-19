@php
    $locale = app()->getLocale();

    $categories = collect(config('cookie-consent.categories', []))
        ->sortBy('order')
        ->all();

    $localeDefaults = config('cookie-consent.locale_defaults.' . $locale)
        ?? config('cookie-consent.locale_defaults.*', []);

    $deniedDefaultsAll = config('cookie-consent.denied_defaults', []);
    $deniedDefaults = $deniedDefaultsAll[$locale] ?? $deniedDefaultsAll['*'] ?? [];

    $cookieName = config('cookie-consent.cookie_name', 'cookie_consent') . '_' . $locale;
    $cookieDuration = config('cookie-consent.cookie_duration', 365);

    $initialCategories = collect($categories)->mapWithKeys(function ($cat, $key) use ($localeDefaults) {
        if (!empty($cat['required'])) {
            return [$key => true];
        }
        return [$key => $localeDefaults[$key] ?? false];
    });
@endphp

<div
    x-data="cookieConsent()"
    x-on:open-cookie-consent.window="show = true"
    x-show="show"
    x-cloak
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="opacity-0 scale-95"
    x-transition:enter-end="opacity-100 scale-100"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100 scale-100"
    x-transition:leave-end="opacity-0 scale-95"
    class="fixed inset-0 z-[9999] flex items-center justify-center p-4 pointer-events-none"
    role="dialog"
    aria-label="{{ __('cookie-consent.consent_title') }}"
>
    <div class="w-[90vw] max-w-[900px] bg-white overflow-hidden pointer-events-auto" style="box-shadow: 0 30px 80px -10px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(0, 0, 0, 0.08);">

        {{-- Tabs --}}
        <div class="flex shrink-0 bg-gray-100">
            <button
                type="button"
                @click="activeTab = 'consent'"
                :class="activeTab === 'consent' ? 'bg-white text-black border-b-2 border-[var(--cc-accent)]' : 'text-black/60 hover:text-black hover:bg-gray-50'"
                class="flex-1 py-4 px-6 text-base font-medium transition-colors cursor-pointer"
            >
                {{ __('cookie-consent.tab_consent') }}
            </button>
            <button
                type="button"
                @click="activeTab = 'about'"
                :class="activeTab === 'about' ? 'bg-white text-black border-b-2 border-[var(--cc-accent)]' : 'text-black/60 hover:text-black hover:bg-gray-50'"
                class="flex-1 py-4 px-6 text-base font-medium transition-colors cursor-pointer"
            >
                {{ __('cookie-consent.tab_about') }}
            </button>
        </div>

        {{-- Content --}}
        <div class="overflow-y-auto max-h-[50vh] p-6 sm:p-8">

            <div x-show="activeTab === 'consent'">
                <h2 class="text-lg font-semibold text-black mb-2">{{ __('cookie-consent.consent_title') }}</h2>
                <p class="text-base text-black/80 mb-6">{{ __('cookie-consent.consent_text') }}</p>

                <div class="space-y-3">
                    @foreach ($categories as $key => $category)
                        <div class="flex items-center gap-6 py-4 px-5 bg-gray-50">
                            <div class="flex-1 min-w-0">
                                <span class="text-base font-medium text-black">{{ __('cookie-consent.' . $key . '_title') }}</span>
                                <p class="text-sm text-black/70 mt-1">{{ __('cookie-consent.' . $key . '_description') }}</p>
                            </div>
                            @if (!empty($category['required']))
                                <div class="cc-toggle active locked" title="{{ __('cookie-consent.always_active') }}">
                                    <div class="cc-toggle-knob"></div>
                                </div>
                            @else
                                <div
                                    class="cc-toggle"
                                    :class="{ 'active': categories.{{ $key }} }"
                                    @click="categories.{{ $key }} = !categories.{{ $key }}"
                                    role="switch"
                                    :aria-checked="categories.{{ $key }}"
                                    tabindex="0"
                                    @keydown.enter="categories.{{ $key }} = !categories.{{ $key }}"
                                    @keydown.space.prevent="categories.{{ $key }} = !categories.{{ $key }}"
                                >
                                    <div class="cc-toggle-knob"></div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <div x-show="activeTab === 'about'">
                <h2 class="text-lg font-semibold text-black mb-2">{{ __('cookie-consent.about_title') }}</h2>
                <p class="text-base text-black/80 mb-4">{{ __('cookie-consent.about_text') }}</p>
                <p class="text-base text-black/80">
                    {!! __('cookie-consent.about_more', [
                        'link' => '<a href="' . e(__('cookie-consent.privacy_policy_url')) . '" class="text-[var(--cc-accent)] underline hover:no-underline">' . e(__('cookie-consent.privacy_policy')) . '</a>',
                    ]) !!}
                </p>
            </div>
        </div>

        {{-- Buttons --}}
        <div class="flex flex-col sm:flex-row gap-3 p-6 border-t border-gray-200 bg-gray-50">
            <button
                type="button"
                @click="deny()"
                class="flex-1 px-5 py-3 text-base font-medium text-gray-700 bg-white border border-gray-300 cursor-pointer hover:bg-gray-50 transition-colors"
            >
                {{ __('cookie-consent.deny') }}
            </button>
            <button
                type="button"
                @click="acceptSelection()"
                class="flex-1 px-5 py-3 text-base font-medium text-gray-700 bg-white border border-gray-300 cursor-pointer hover:bg-gray-50 transition-colors"
            >
                {{ __('cookie-consent.accept_selection') }}
            </button>
            <button
                type="button"
                @click="acceptAll()"
                class="flex-1 px-5 py-3 text-base font-medium text-white bg-[var(--cc-accent)] cursor-pointer hover:opacity-90 transition-colors"
            >
                {{ __('cookie-consent.accept_all') }}
            </button>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            window.getCookieConsent = function(category) {
                var raw = window.getCookie(@json($cookieName));
                if (!raw) return false;
                try {
                    var consent = JSON.parse(decodeURIComponent(raw));
                    return consent.categories && consent.categories[category] === true;
                } catch (e) {
                    return false;
                }
            };

            function cookieConsent() {
                var cfg = {
                    cookieName: @json($cookieName),
                    cookieDuration: @json($cookieDuration),
                    categories: @json($categories),
                    deniedDefaults: @json($deniedDefaults),
                };

                function buildSignals(categories) {
                    var signals = Object.assign({}, cfg.deniedDefaults);
                    for (var key in categories) {
                        if (categories[key] && cfg.categories[key]) {
                            var catSignals = cfg.categories[key].consent_signals || {};
                            for (var signal in catSignals) {
                                signals[signal] = catSignals[signal];
                            }
                        }
                    }
                    return signals;
                }

                return {
                    show: false,
                    activeTab: 'consent',
                    categories: @json($initialCategories),

                    init() {
                        var existing = this.readConsent();
                        if (existing && existing.categories) {
                            for (var key in this.categories) {
                                if (typeof existing.categories[key] !== 'undefined') {
                                    this.categories[key] = existing.categories[key];
                                }
                            }
                            this.applyConsent();
                        } else {
                            this.show = true;
                        }
                    },

                    readConsent() {
                        var raw = window.getCookie(cfg.cookieName);
                        if (!raw) return null;
                        try {
                            return JSON.parse(decodeURIComponent(raw));
                        } catch (e) {
                            return null;
                        }
                    },

                    saveConsent() {
                        var consent = {
                            id: 'cc_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9),
                            timestamp: new Date().toISOString(),
                            categories: Object.assign({}, this.categories),
                        };
                        window.setCookie(cfg.cookieName, encodeURIComponent(JSON.stringify(consent)), cfg.cookieDuration);
                    },

                    applyConsent() {
                        var signals = buildSignals(this.categories);
                        if (typeof gtag === 'function') {
                            gtag('consent', 'update', signals);
                            gtag('set', 'ads_data_redaction', signals.ad_storage !== 'granted');
                            window.dataLayer = window.dataLayer || [];
                            window.dataLayer.push({
                                event: 'consent_updated',
                                consent_categories: Object.assign({}, this.categories),
                            });
                        }
                        window.dispatchEvent(new CustomEvent('consent-changed', {
                            detail: { categories: Object.assign({}, this.categories) }
                        }));
                    },

                    acceptAll() {
                        for (var key in this.categories) {
                            this.categories[key] = true;
                        }
                        this.saveAndApply();
                    },

                    acceptSelection() {
                        this.saveAndApply();
                    },

                    deny() {
                        for (var key in this.categories) {
                            if (!cfg.categories[key] || !cfg.categories[key].required) {
                                this.categories[key] = false;
                            }
                        }
                        this.saveAndApply();
                    },

                    saveAndApply() {
                        this.saveConsent();
                        this.applyConsent();
                        this.show = false;
                    },
                };
            }
        </script>
    @endpush
@endonce
