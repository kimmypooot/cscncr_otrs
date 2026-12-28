<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\MaintenanceMode;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes the public pages when the shared maintenance flag is on.
 *
 * The flag lives in `system_settings` and is set from the legacy
 * admin/hrd/maintenance.php. Both applications read it, so the office gets one
 * switch rather than one per app — see App\Services\MaintenanceMode for why
 * that matters.
 *
 * Deliberately NOT applied to every route. The legacy gates 19 public pages but
 * leaves verify.php and the document-submission pages open, and this mirrors
 * that: a printed document's authenticity has nothing to do with whether
 * registration is accepting traffic, and someone standing in front of a
 * document they need to confirm should not be told to come back later.
 * Authenticated staff bypass the gate entirely, which is how HRD can still
 * reach the admin side to switch it back off.
 */
class EnforceMaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        // Any authenticated staff session passes: field offices and HRD alike
        // retain access, matching the legacy rule.
        if ($request->user() !== null) {
            return $next($request);
        }

        $status = $request->routeIs('home', 'trainings.index', 'public.help')
            ? MaintenanceMode::recent()
            : MaintenanceMode::settings();

        if (! $status['enabled']) {
            return $next($request);
        }

        // 503 with Retry-After, so crawlers treat this as a temporary outage
        // and do not drop the pages from their index.
        if ($request->expectsJson()) {
            return response()->json([
                'success'     => false,
                'maintenance' => true,
                'message'     => 'The system is currently undergoing scheduled maintenance. Please try again later.',
            ], 503)->header('Retry-After', '300');
        }

        // Inertia shows plain HTML in a popup over the page, so load the address in full instead.
        if ($request->isMethod('GET') && $request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        return response()
            ->view('maintenance', [
                'title'   => $status['title'],
                'message' => $status['message'],
                'eta'     => $status['eta'],
            ], 503)
            ->header('Retry-After', '300');
    }
}
