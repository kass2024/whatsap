<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ config('app.name') }} — secure WhatsApp support inbox for Parrot Canada staff.">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title', __('Sign in').' | '.config('app.name', 'WA Support'))</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=3">
    <link rel="shortcut icon" type="image/png" href="{{ asset('favicon.png') }}?v=3">
    <link rel="apple-touch-icon" href="{{ asset('img/parrot_canada_logo.png') }}?v=3">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('css/parrot-guest.css') }}?v=3">
    @stack('head')
</head>
<body class="parrot-guest">
    <div class="parrot-shell">
        <aside class="parrot-brand-panel" aria-label="{{ __('Product') }}">
            <div class="parrot-logo-wrap" aria-hidden="true">
                @include('partials.wa-brand-mark')
            </div>
            <h1>{{ config('app.name', 'WA Support') }}</h1>
            <p class="lead">
                {!! __('A secure <strong>WhatsApp</strong> inbox for Parrot Canada staff — live conversations, Meta’s <strong>24-hour window</strong>, smart follow-up templates, and chat transfer so the right colleague can help every customer.') !!}
            </p>
        </aside>

        <section class="parrot-form-panel">
            <div class="parrot-form-panel-inner">
                <div class="parrot-mobile-brand">
                    <div class="logo-sm">
                        @include('partials.wa-brand-mark')
                    </div>
                    <h2>{{ config('app.name', 'WA Support') }}</h2>
                    <p>{{ __('Staff sign in') }}</p>
                </div>

                {{ $slot }}
            </div>
        </section>
    </div>
</body>
</html>
