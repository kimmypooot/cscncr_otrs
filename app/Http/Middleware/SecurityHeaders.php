<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** What browsers are told on every response, error pages and files included. */
class SecurityHeaders
{
    private const HEADERS = [
        // No page here belongs inside another website's page.
        'X-Frame-Options'        => 'DENY',
        // An uploaded file must never be guessed to be a web page.
        'X-Content-Type-Options' => 'nosniff',
        // Verification and password-reset addresses are secrets; other sites get only the domain.
        'Referrer-Policy'        => 'strict-origin-when-cross-origin',
        // QR codes are read by the phone's own camera app, not by a page.
        'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = self::HEADERS;

        if ($request->secure()) {
            // shortcut: 30 days, because browsers remember it and it cannot be taken back sooner; raise to a year once the live site has run on it.
            $headers['Strict-Transport-Security'] = 'max-age=2592000';
        }

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}
