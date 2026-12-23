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
 * 403 rather than a redirect: a field-office account is legitimately signed in,
 * so bouncing it to the login page would be a lie about what went wrong.
 */
class EnsureHrdAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof StaffUser && $user->isHrdAdmin(), 403);

        return $next($request);
    }
}
