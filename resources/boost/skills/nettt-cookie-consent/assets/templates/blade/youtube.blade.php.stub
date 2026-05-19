@props(['url'])

@if ($url)
    <div
        x-data="{ allowed: window.getCookieConsent('marketing') }"
        @consent-changed.window="allowed = $event.detail.categories.marketing === true"
        class="relative w-full bg-gray-200"
        style="padding-bottom: 56.25%;"
    >
        <template x-if="allowed">
            <iframe
                class="absolute top-0 left-0 w-full h-full"
                src="{{ $url }}"
                frameborder="0"
                allowfullscreen
            ></iframe>
        </template>
        <template x-if="!allowed">
            <div class="absolute inset-0 bg-gray-800 text-white flex items-center justify-center text-center p-4">
                <div>
                    <p class="text-lg font-medium mb-2">
                        {{ __('cookie-consent.youtube_placeholder_title') }}
                    </p>
                    <p class="mb-4 text-sm text-white/80">
                        {{ __('cookie-consent.youtube_placeholder_text') }}
                    </p>
                    <button @click="$dispatch('open-cookie-consent')" class="bg-[var(--cc-accent)] hover:opacity-75 px-4 py-2 rounded cursor-pointer">
                        {{ __('cookie-consent.change_settings') }}
                    </button>
                </div>
            </div>
        </template>
    </div>
@endif
