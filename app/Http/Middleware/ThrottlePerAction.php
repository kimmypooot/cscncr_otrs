<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Laravel's `throttle`, with a count for each route.
 *
 * Laravel keeps one count per person, or per internet address for visitors, that
 * every `throttle:10,5` in the app adds to. Ten people logging in from one office
 * would then use up a colleague's ten group registrations.
 *
 * Routes that should share a count name it: `throttle:10,5,document-intake`.
 */
class ThrottlePerAction extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        // A limiter by name, such as `throttle:login`, has its own key. The parent knows it by the number of arguments.
        if (func_num_args() === 3) {
            return parent::handle($request, $next, $maxAttempts);
        }

        if ($prefix === '') {
            $prefix = ($request->route()?->getName() ?? $request->route()?->uri() ?? '') . '|';
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
