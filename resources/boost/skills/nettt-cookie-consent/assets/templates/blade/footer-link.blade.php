{{-- Cookie preferences link — plaats deze in de footer van je layout. --}}
<button
    type="button"
    onclick="window.dispatchEvent(new CustomEvent('open-cookie-consent'))"
    class="transition-all hover:text-[var(--cc-accent)] cursor-pointer"
>
    {{ __('cookie-consent.change_settings') }}
</button>
