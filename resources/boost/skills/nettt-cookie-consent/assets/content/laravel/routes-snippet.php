<?php

// Snippet voor routes/web.php — registreert de cookies-pagina per locale.
// De default-route '/cookies' valt terug op de actieve app-locale.
// Voor strikte locale-prefixed routes: gebruik de andere registraties.

use Illuminate\Support\Facades\Route;

Route::get('/cookies', function () {
    $locale = app()->getLocale();
    $path = resource_path("content/cookies-en-privacy.{$locale}.md");

    if (! file_exists($path)) {
        $path = resource_path('content/cookies-en-privacy.nl.md');
    }

    return view('pages.cookies', [
        'content' => file_get_contents($path),
    ]);
})->name('cookies');

// Optioneel: aparte routes per taal-prefix (handig voor multi-language sites
// die geen locale-middleware gebruiken).
//
// foreach (['nl', 'de', 'en', 'fr'] as $loc) {
//     Route::get("/{$loc}/cookies", function () use ($loc) {
//         app()->setLocale($loc);
//         return view('pages.cookies', [
//             'content' => file_get_contents(resource_path("content/cookies-en-privacy.{$loc}.md")),
//         ]);
//     })->name("cookies.{$loc}");
// }
