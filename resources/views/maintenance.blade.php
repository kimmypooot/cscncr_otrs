{{--
    The public maintenance page.

    Deliberately self-contained: no Vite bundle, no webfont, no JavaScript. This
    page has to render when the system is already in a bad state, so it must not
    depend on the asset pipeline it would normally sit behind. The styling is
    inline for the same reason, in the public site's blue and yellow.

    Title, message and ETA come from the shared `system_settings` rows, so
    whatever HRD typed into the legacy maintenance screen is what appears here.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Temporary outage: ask crawlers not to index this stand-in page, but the
         503 status is what tells them the URL itself is still good. --}}
    <meta name="robots" content="noindex, nofollow">
    <title>System Under Maintenance — OTRS</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48">
    <link rel="icon" href="{{ asset('favicon.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ asset('favicon-192.png') }}" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            background: radial-gradient(90% 120% at 85% 10%, #1a22c9 0%, #010483 48%, #01034f 100%);
            color: #fff;
            font-family: Poppins, system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
            text-align: center;
        }

        main { width: 100%; max-width: 34rem; }
        .seal { width: 80px; height: 80px; padding: 4px; border-radius: 50%; background: #fff; }
        h1 { margin: 1.25rem 0 1rem; font-size: 2.125rem; line-height: 1.25; overflow-wrap: anywhere; }
        .message { margin: 0; font-size: 1.125rem; overflow-wrap: anywhere; }
        .eta { margin: 1.5rem 0 0; padding: 1rem 1.25rem; border-radius: 0.75rem; background: rgba(255, 255, 255, 0.12); }
        .contact, .verify { margin: 1.5rem 0 0; }
        a { color: #fff; font-weight: 600; text-underline-offset: 4px; text-decoration-color: #ffc72c; }
        a:focus-visible { outline: 3px solid #ffc72c; outline-offset: 3px; border-radius: 2px; }
    </style>
</head>
<body>
    <main>
        <img
            src="{{ asset('assets/csc-seal.png') }}"
            alt="Civil Service Commission"
            class="seal"
            width="72"
            height="72"
        >

        <h1>{{ $title }}</h1>

        <p class="message">{{ $message }}</p>

        @if (filled($eta))
            <p class="eta">Expected back by <strong>{{ $eta }}</strong></p>
        @endif

        <p class="contact">
            Need assistance? Reach us at
            <a href="mailto:roncr.hrd@csc.gov.ph">roncr.hrd@csc.gov.ph</a>
            or <a href="tel:+63287811156">(02) 8781-1156</a>.
        </p>

        {{-- Document verification stays open during maintenance, so anyone
             holding a printed document can still confirm it. --}}
        <p class="verify">
            Verifying a document? <a href="{{ route('verification.about') }}">Document verification</a> is still available.
        </p>
    </main>
</body>
</html>
