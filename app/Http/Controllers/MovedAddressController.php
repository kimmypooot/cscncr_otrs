<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Sends an address from before the staff pages moved under /admin and the
 * participants' under /participant to where it is now. Emails already sent,
 * bookmarks and printed codes still use the earlier ones.
 */
class MovedAddressController extends Controller
{
    private const RENAMED = [
        'admin'        => 'dashboard',
        'participant'  => 'my-trainings.index',
        'participants' => 'participants.manage',
    ];

    public function __invoke(Request $request, Router $router): RedirectResponse
    {
        $path = $request->path();
        $query = $request->getQueryString() === null ? '' : '?' . $request->getQueryString();

        if (isset(self::RENAMED[$path]) && $request->isMethodSafe()) {
            return redirect()->to(route(self::RENAMED[$path]) . $query, 307);
        }

        foreach (['admin', 'participant'] as $area) {
            $moved = $area . '/' . $path;

            try {
                $route = $router->getRoutes()->match(Request::create('/' . $moved, $request->method()));
            } catch (HttpExceptionInterface) {
                continue;
            }

            if (! $route->isFallback) {
                // 307 keeps a form post a post, from a page opened before the move.
                return redirect()->to(url($moved) . $query, 307);
            }
        }

        abort(404);
    }
}
