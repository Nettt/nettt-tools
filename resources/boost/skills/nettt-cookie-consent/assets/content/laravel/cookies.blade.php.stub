{{--
    Cookies-pagina die de juiste markdown-content per locale laadt.
    Plaats deze view onder resources/views/pages/cookies.blade.php
    (of waar je hem ook wilt).

    Verwacht dat resources/content/cookies-en-privacy.{locale}.md bestaat.
    Valt terug op NL als de actieve locale geen vertaling heeft.

    Geregistreerd via een route — zie cookies.php in dezelfde skill-folder.
--}}
@extends('layouts.app')

@section('title', __('cookie-consent.about_title'))

@section('content')
    <article class="prose max-w-3xl mx-auto px-4 py-12">
        <h1>{{ __('cookie-consent.about_title') }}</h1>

        {!! \Illuminate\Support\Str::markdown($content ?? '') !!}
    </article>
@endsection
