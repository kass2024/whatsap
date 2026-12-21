<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ config('app.name') }} — secure WhatsApp support inbox for Parrot Canada staff.">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ config('app.name', 'WA Support') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=3">
    <link rel="shortcut icon" type="image/png" href="{{ asset('favicon.png') }}?v=3">
    <link rel="apple-touch-icon" href="{{ asset('img/parrot_canada_logo.png') }}?v=3">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/parrot-guest.css') }}?v=3">
</head>
<body class="parrot-welcome">
    <div class="parrot-welcome-inner parrot-welcome-inner--login-only">
        <div class="parrot-welcome-hero parrot-welcome-hero--login-only">
            <div class="parrot-welcome-brand">
                <div class="parrot-welcome-logo" aria-hidden="true">
                    <img
                        src="{{ asset('img/parrot_canada_logo.png') }}?v=3"
                        alt="Parrot Canada"
                        width="120"
                        height="120"
                    >
                </div>
                <p class="parrot-welcome-eyebrow">{{ config('app.name', 'WA Support') }}</p>
                <h1>{{ __('WhatsApp support for your team') }}</h1>
                <p>
                    {{ __('A secure staff inbox for Parrot Canada WhatsApp conversations — follow customers in real time, respect Meta’s 24-hour messaging window, send smart follow-up templates when a chat expires, and transfer conversations to the right colleague. Built for HQ staff and administrators.') }}
                </p>
                <div class="parrot-welcome-actions">
                    @if (Route::has('login'))
                        <a class="parrot-btn-primary" href="{{ route('login') }}">
                            <i class="fas fa-right-to-bracket" aria-hidden="true"></i>
                            {{ __('Staff / admin login') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <p class="parrot-welcome-footer">
            <span class="parrot-status-dot">
                <span class="dot" aria-hidden="true"></span>
                {{ __('Secure staff access') }}
            </span>
            <span aria-hidden="true"> · </span>
            {{ config('app.name') }}
        </p>
    </div>
</body>
</html>
