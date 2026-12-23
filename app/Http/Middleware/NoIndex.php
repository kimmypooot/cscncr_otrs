<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a page out of search indexes.
 *
 * The Vue pages carry <meta name="robots" content="noindex, nofollow">, but
 * Inertia injects that CLIENT-SIDE: without SSR the served HTML is just the app
 * shell, so any crawler that does not execute JavaScript never sees it. The
 * legacy page emits the tag server-side in its raw HTML.
 *
 * This header carries the same instruction regardless of JavaScript, which is
 * what the external-submission page needs — its URL is handed out off-line with
 * a shared passphrase and has no business turning up in a search result.
 */
class NoIndex
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow', false);

        return $response;
    }
}
