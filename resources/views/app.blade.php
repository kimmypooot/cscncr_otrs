<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        {{-- What Facebook, Messenger and search engines show for a link. Here, because they do not run JavaScript. --}}
        @php($preview ??= [
            'title'       => 'CSC NCR Online Training Registration System',
            'description' => 'Register for CSC NCR trainings, follow your payment, and keep every certificate in one account.',
        ])
        <meta name="description" content="{{ $preview['description'] }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="CSC National Capital Region">
        <meta property="og:title" content="{{ $preview['title'] }}">
        <meta property="og:description" content="{{ $preview['description'] }}">
        @isset($preview['url'])
            <meta property="og:url" content="{{ $preview['url'] }}">
        @endisset
        <meta property="og:image" content="{{ $preview['image'] ?? asset('assets/share-preview.png') }}">
        <meta property="og:image:alt" content="{{ $preview['image_alt'] ?? 'CSC National Capital Region, Online Training Registration System' }}">
        @empty($preview['image'])
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
        @endempty
        <meta name="twitter:card" content="summary_large_image">

        <link rel="icon" href="{{ asset('favicon.ico?v=2') }}" sizes="16x16 32x32 48x48">
        <link rel="icon" href="{{ asset('favicon.png?v=2') }}" type="image/png" sizes="32x32">
        <link rel="icon" href="{{ asset('favicon-192.png?v=2') }}" type="image/png" sizes="192x192">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png?v=2') }}">

        @fonts

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link
            href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400&display=swap"
            rel="stylesheet"
        >

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
