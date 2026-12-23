{{--
    The public maintenance page.

    Deliberately self-contained: no Vite bundle, no webfont, no JavaScript. This
    page has to render when the system is already in a bad state, so it must not
    depend on the asset pipeline it would normally sit behind. The styling is
    inline for the same reason, and the palette is the legacy app's own
    (#012970 navy, #4154f1 indigo, #f6f9ff wash).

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
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        :root {
            --navy: #012970;
            --indigo: #4154f1;
            --wash: #f6f9ff;
            --ink: #0b1b3a;
            --muted: #5b6b8c;
            --line: #dde4f3;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: var(--wash);
            color: var(--ink);
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
        }

        .card {
            width: 100%;
            max-width: 34rem;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 0.75rem;
            padding: 2.5rem 2rem;
            text-align: center;
        }

        .seal { width: 72px; height: 72px; margin: 0 auto 1.25rem; display: block; }

        h1 {
            margin: 0 0 0.75rem;
            font-size: 1.5rem;
            line-height: 1.3;
            color: var(--navy);
        }

        .message { margin: 0 0 1.5rem; color: var(--muted); }

        .eta {
            margin: 0 0 1.5rem;
            padding: 0.75rem 1rem;
            background: var(--wash);
            border: 1px solid var(--line);
            border-radius: 0.5rem;
            font-size: 0.9375rem;
        }

        .eta strong { color: var(--navy); }

        .contact {
            margin: 0;
            padding-top: 1.5rem;
            border-top: 1px solid var(--line);
            font-size: 0.9375rem;
            color: var(--muted);
        }

        .contact a { color: var(--indigo); text-decoration: none; }
        .contact a:hover, .contact a:focus { text-decoration: underline; }
        .contact a:focus-visible { outline: 2px solid var(--indigo); outline-offset: 2px; }

        .verify {
            margin: 1rem 0 0;
            font-size: 0.875rem;
            color: var(--muted);
        }

        @media (prefers-color-scheme: dark) {
            body { background: #0a1326; color: #e8eefc; }
            .card { background: #0f1b33; border-color: #24355a; }
            h1 { color: #8ea2ff; }
            .message, .contact, .verify { color: #9aabcd; }
            .eta { background: #1a2a4a; border-color: #24355a; }
            .eta strong { color: #8ea2ff; }
            .contact { border-top-color: #24355a; }
            .contact a { color: #8ea2ff; }
        }
    </style>
</head>
<body>
    <main class="card">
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
            Verifying a document? <a href="{{ url('verify') }}">Document verification</a> is still available.
        </p>
    </main>
</body>
</html>
