<?php

namespace App\Http\Middleware;

use App\Models\StaffUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route to HRD administrators.
 *
 * `auth` alone is not enough here. All 25 accounts in `users_cscncr` can sign
 * in — one HRD administrator and 24 field-office accounts — and the Document
 * Management module belongs to HRD alone. The legacy app enforces this with its
 * own `role === 'admin' && type === 'hrd'` guard on every admin/hrd/ endpoint;
 * this is the same rule, applied once as middleware.
 *
 * This runs BEFORE `auth`, which is deliberate but not obvious. bootstrap/app.php
 * puts it in the priority list ahead of SubstituteBindings so the permission
 * check happens before route-model binding; `Authenticate` is not in that list,
 * so it sorts after. The consequence is that this middleware sees anonymous
 * requests too, and has to handle them itself — otherwise someone following a
 * bookmarked link gets a bare 403 instead of the login page. It did exactly that
 * until this was fixed.
 *
 * So: not signed in at all is `auth`'s business, and the request is handed on for
 * `auth` to redirect. Signed in but not HRD gets 403 rather than a redirect,
 * because a field-office account is legitimately signed in and bouncing it to
 * the login page would be a lie about what went wrong.
 */
class EnsureHrdAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Let `auth` deal with an anonymous request in its own idiom: a redirect
        // to the login page for a web request, 401 for an expectsJson one.
        if ($user === null) {
            return $next($request);
        }

        abort_unless($user instanceof StaffUser && $user->isHrdAdmin(), 403);

        return $next($request);
    }
}
