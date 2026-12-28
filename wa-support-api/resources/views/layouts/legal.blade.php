<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description', 'Parrot Support — staff WhatsApp inbox for Parrot Canada Visa Consultant.')">
    <title>@yield('title') | Parrot Support</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=3">
    <link rel="apple-touch-icon" href="{{ asset('img/parrot_canada_logo.png') }}?v=3">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --green: #427431; --green-deep: #2f5a26; --text: #1e293b; --muted: #64748b; --line: #e2e8f0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Inter, system-ui, sans-serif; color: var(--text); background: #f8faf8; line-height: 1.6; }
        header { background: linear-gradient(165deg, var(--green) 0%, var(--green-deep) 100%); color: #fff; padding: 28px 20px 32px; }
        header .wrap, main, footer .wrap { max-width: 760px; margin: 0 auto; }
        header a.brand { display: flex; align-items: center; gap: 12px; color: #fff; text-decoration: none; font-weight: 700; }
        header img { width: 44px; height: 44px; border-radius: 999px; object-fit: cover; background: #fff; }
        header h1 { margin: 18px 0 6px; font-size: 1.75rem; }
        header p { margin: 0; opacity: 0.92; }
        main { padding: 28px 20px 48px; }
        h2 { font-size: 1.15rem; margin: 28px 0 8px; color: var(--green-deep); }
        p, li { color: #334155; }
        ul { padding-left: 1.2rem; }
        a { color: var(--green); }
        footer { border-top: 1px solid var(--line); padding: 20px; color: var(--muted); font-size: 0.9rem; }
        nav.legal-nav { display: flex; gap: 16px; flex-wrap: wrap; margin-top: 12px; }
        nav.legal-nav a { color: #fff; }
    </style>
</head>
<body>
    <header>
        <div class="wrap">
            <a class="brand" href="{{ url('/support') }}">
                <img src="{{ asset('img/parrot_canada_logo.png') }}?v=3" alt="Parrot Canada">
                <span>Parrot Support</span>
            </a>
            <h1>@yield('heading')</h1>
            <p>@yield('lead')</p>
            <nav class="legal-nav">
                <a href="{{ url('/privacy') }}">Privacy Policy</a>
                <a href="{{ url('/support') }}">Support</a>
                <a href="{{ url('/login') }}">Staff sign in</a>
            </nav>
        </div>
    </header>
    <main>
        @yield('content')
    </main>
    <footer>
        <div class="wrap">
            Parrot Canada Visa Consultant ·
            <a href="mailto:infos@visaconsultantcanada.com">infos@visaconsultantcanada.com</a>
        </div>
    </footer>
</body>
</html>
