<!DOCTYPE html>
<html lang="vi">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="{{ \App\Http\Middleware\PreventSearchIndexing::DIRECTIVE }}">

        <title>@yield('title') — {{ config('app.name') }}</title>
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;800&display=swap" rel="stylesheet">

        <style>
            :root {
                color-scheme: light;
                --ink: #0c2340;
                --muted: #64748b;
                --paper: #f8fafc;
            }

            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                min-height: 100vh;
                display: grid;
                place-items: center;
                padding: 1.5rem;
                background:
                    radial-gradient(circle at 18% 12%, rgba(12, 35, 64, 0.07), transparent 26%),
                    var(--paper);
                color: var(--ink);
                font-family: "Be Vietnam Pro", "Segoe UI", sans-serif;
            }

            main {
                width: min(100%, 28rem);
                text-align: center;
            }

            .brand {
                display: inline-flex;
                align-items: center;
                gap: 0.65rem;
                color: var(--ink);
                font-size: 0.95rem;
                font-weight: 800;
                letter-spacing: -0.03em;
            }

            .mark {
                display: block;
                width: 2.25rem;
                height: 2.25rem;
                flex: none;
                object-fit: cover;
                object-position: center;
            }

            .code {
                margin: 1.75rem 0 0.25rem;
                font-size: clamp(4rem, 12vw, 5.25rem);
                font-weight: 800;
                letter-spacing: -0.07em;
                line-height: 1;
            }

            h1 {
                margin: 0;
                font-size: 1.35rem;
                font-weight: 800;
                letter-spacing: -0.03em;
            }

            p {
                margin: 0.65rem auto 0;
                max-width: 24rem;
                color: var(--muted);
                line-height: 1.65;
            }

            a {
                display: inline-flex;
                margin-top: 1.6rem;
                padding: 0.72rem 1.15rem;
                border-radius: 0.8rem;
                background: #0c2340;
                color: #f8fafc;
                font-weight: 600;
                text-decoration: none;
            }
        </style>
    </head>
    <body>
        <main>
            <div class="brand">
                <img class="mark" src="{{ asset('logo/logo.svg') }}" alt="" width="36" height="36">
                {{ config('app.name') }}
            </div>
            <div class="code">@yield('code')</div>
            <h1>@yield('title')</h1>
            <p>@yield('message')</p>
            <a href="{{ url('/') }}">Về trang chủ</a>
        </main>
    </body>
</html>
