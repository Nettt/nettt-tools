{{--
    Drop-in snippet voor je hoofd-layout (resources/views/layouts/app.blade.php).

    Te integreren:
    1. Pas <html> aan zodat hij server-side de juiste class krijgt (FOUC-vrij bij cookies).
    2. Voeg de skip-link toe direct na <body>.
    3. Voeg <main id="main-content" tabindex="-1"> toe.
    4. Include het accessibility-toggles component in je header.
--}}

@php
    // Server-side class-detectie uit cookies (optioneel — alleen als je cookies gebruikt voor persistence)
    $a11yClasses = collect([
        'contrast' => json_decode(request()->cookie('a11y_contrast') ?? 'false', true) === true,
        'bigger_font' => json_decode(request()->cookie('a11y_bigger_font') ?? 'false', true) === true,
    ])->filter()->keys()->implode(' ');
@endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="{{ $a11yClasses }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name'))</title>

    {{-- localStorage FOUC-prevention (gebruik dit ALS je localStorage als persistence kiest) --}}
    <script>
        (function () {
            try {
                var c = JSON.parse(localStorage.getItem('a11y_contrast'));
                var b = JSON.parse(localStorage.getItem('a11y_bigger_font'));
                if (c === true) document.documentElement.classList.add('contrast');
                if (b === true) document.documentElement.classList.add('bigger_font');
            } catch (e) {}
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    {{-- Skip-to-content (WCAG 2.4.1) --}}
    <a href="#main-content" class="skip-link">{{ __('a11y.skip_to_content') }}</a>

    <header>
        {{-- ... je nav ... --}}
        <x-a11y-toggles />
    </header>

    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    <footer>
        {{-- ... --}}
    </footer>
</body>
</html>
