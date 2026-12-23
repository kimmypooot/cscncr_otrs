<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Signs staff out after 30 minutes idle or 12 hours, as the legacy Security::enforceSessionTimeout() does. */
class ExpireStaffSession
{
    private const IDLE = 1800;

    private const ABSOLUTE = 43200;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return $next($request);
        }

        $session = $request->session();
        $now = now()->getTimestamp();
        $idle = $now - $session->get('staff_last_seen', $now) > self::IDLE;

        if ($idle || $now - $session->get('staff_started', $now) > self::ABSOLUTE) {
            // invalidate() rather than logout(): nobody pressed Log Out, so no LOGOUT entry.
            $session->invalidate();

            return redirect()->guest(route('login'))->with('status', $idle
                ? 'You were signed out after 30 minutes of inactivity. Please log in again to continue.'
                : 'For security, sessions end after 12 hours. Please log in again to continue.');
        }

        $session->put('staff_last_seen', $now);
        $session->put('staff_started', $session->get('staff_started', $now));

        return $next($request);
    }
}
