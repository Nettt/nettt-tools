{{--
    Blade component: resources/views/components/a11y-toggles.blade.php

    Gebruik in templates:
        <x-a11y-toggles />

    Vereist:
    - Alpine.js v3
    - Alpine.store('a11y') (uit examples/alpine/alpine-store.js)
    - Tailwind v3/v4 met `contrast:` variant
    - Translation-keys onder `a11y.*` of vervang door inline NL strings

    Verbeterd t.o.v. dezorggroep-bron:
    - <button type="button"> ipv <a href="#"> (semantisch correct)
    - aria-pressed reflecteert toggle-status
    - aria-label voor screenreader-context
--}}

<div class="flex items-center gap-2">
    {{-- Contrast toggle --}}
    <button type="button"
            @click="$store.a11y.toggle('contrast')"
            :aria-pressed="$store.a11y.contrast.toString()"
            :aria-label="$store.a11y.contrast
                ? '{{ __('a11y.contrast_toggle_off_label') }}'
                : '{{ __('a11y.contrast_toggle_on_label') }}'"
            class="inline-flex items-center gap-1 px-2 py-1 rounded
                   focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2
                   contrast:hover:underline duration-200">
        <svg aria-hidden="true" focusable="false" width="19" height="19" viewBox="0 0 20 20" fill="currentColor">
            <path d="M10 0a10 10 0 100 20 10 10 0 000-20zm0 18a8 8 0 110-16 8 8 0 010 16zm0-15v14a7 7 0 000-14z"/>
        </svg>
        <span class="text-sm">
            <span x-show="!$store.a11y.contrast">{{ __('a11y.contrast_on') }}</span>
            <span x-show="$store.a11y.contrast" x-cloak>{{ __('a11y.contrast_off') }}</span>
        </span>
    </button>

    {{-- Bigger font toggle --}}
    <button type="button"
            @click="$store.a11y.toggle('bigger_font')"
            :aria-pressed="$store.a11y.bigger_font.toString()"
            :aria-label="$store.a11y.bigger_font
                ? '{{ __('a11y.font_smaller_label') }}'
                : '{{ __('a11y.font_bigger_label') }}'"
            class="inline-flex items-center gap-1 px-2 py-1 rounded
                   focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2
                   contrast:hover:underline duration-200">
        <svg aria-hidden="true" focusable="false" width="21" height="14" viewBox="0 0 21 14" fill="currentColor">
            <path d="M7.35 0.58a1 1 0 00-1.84 0L.1 12.1a1 1 0 101.84.86l1.3-2.8h6.36l1.3 2.8a1 1 0 101.84-.86L7.35.58zM4.2 8.12L6.43 3.4l2.22 4.72H4.2zM17.26 3.97a3.94 3.94 0 00-2.28.7 1 1 0 001.17 1.66c.32-.21.69-.33 1.11-.33a1.55 1.55 0 011.7 1.35v.12a4.1 4.1 0 00-1.7-.36 3.32 3.32 0 100 6.6 4.06 4.06 0 001.97-.5 1.01 1.01 0 001.76-.69V6.99a3.57 3.57 0 00-3.73-3.02zm0 7.7c-.92 0-1.7-.58-1.7-1.27s.78-1.27 1.7-1.27 1.7.58 1.7 1.27-.78 1.27-1.7 1.27z"/>
        </svg>
        <span class="text-sm">
            <span x-show="!$store.a11y.bigger_font">{{ __('a11y.font_bigger') }}</span>
            <span x-show="$store.a11y.bigger_font" x-cloak>{{ __('a11y.font_smaller') }}</span>
        </span>
    </button>
</div>

{{--
    Voeg toe aan resources/lang/nl/a11y.php:

    <?php
    return [
        'skip_to_content'           => 'Ga naar hoofdonderdeel',
        'contrast_on'               => 'Contrast verhogen',
        'contrast_off'              => 'Normaal contrast',
        'contrast_toggle_on_label'  => 'Verhoog contrast',
        'contrast_toggle_off_label' => 'Zet contrast op normaal',
        'font_bigger'               => 'Grotere letters',
        'font_smaller'              => 'Kleinere letters',
        'font_bigger_label'         => 'Vergroot lettergrootte',
        'font_smaller_label'        => 'Zet lettergrootte op normaal',
    ];
--}}
