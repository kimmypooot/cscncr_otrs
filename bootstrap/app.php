<?php

use App\Http\Controllers\MovedAddressController;
use App\Http\Middleware\EndStaleParticipantSession;
use App\Http\Middleware\EnforceMaintenanceMode;
use App\Http\Middleware\EnsureHrdAdmin;
use App\Http\Middleware\ExpireStaffSession;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottlePerAction;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        // Per-module route files. Each is owned by one module, so separate
        // work cannot collide in a single shared file.
        then: function (): void {
            Route::middleware('web')->group(__DIR__ . '/../routes/passwords.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/certificates.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/backups.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/emails.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/outputs.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/evaluations.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/refunds.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/mailed-receipts.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/agency-requests.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/hrd-office.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/duplicate-accounts.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/test-records.php');
            // Sets its own middleware: phones use it without a session.
            Route::group([], __DIR__ . '/../routes/scanner.php');
            // No 'web' middleware, so a wrong address starts no session and counts no visitor.
            Route::any('{path}', MovedAddressController::class)->where('path', '.*')->fallback();
        },
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // A pasted list of names: trimming would drop an empty first cell and shift the others.
        $middleware->trimStrings(except: ['people']);

        // Sign out every other session when an account's password changes, from
        // either app. The counterpart of the legacy enforcePasswordEpoch().
        $middleware->authenticateSessions();

        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            ExpireStaffSession::class,
            EndStaleParticipantSession::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // 'hrd' gates the Document Management module. Every account in
        // users_cscncr can sign in, but only the HRD administrator may touch
        // documents — mirroring the legacy admin/hrd/ guard.
        $middleware->alias([
            'maintenance' => EnforceMaintenanceMode::class,
            'hrd' => EnsureHrdAdmin::class,
            'throttle' => ThrottlePerAction::class,
        ]);

        // Run the HRD check BEFORE route-model binding.
        //
        // SubstituteBindings sits in the `web` group and would otherwise resolve
        // {document} first, so a field-office account would get 404 for an id
        // that does not exist and 403 for one that does — telling it which
        // document ids are real. Checking permission first makes both 403.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureHrdAdmin::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Errors in the site's own look. The exception's message is never passed on: it can name a model or a table.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            $status = $response->getStatusCode();
            // A page in reply to a save would replace the form and what was typed in it.
            $save = $request->header('X-Inertia') && ! $request->isMethod('GET');

            if ($save || ! in_array($status, [403, 404, 500], true)
                || ($status === 500 && config('app.debug'))
                || $request->is('api/*') || $request->expectsJson() || ! $request->acceptsHtml()) {
                return $response;
            }

            try {
                return Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
            } catch (Throwable) {
                // Whatever broke the page, such as the database, can break this one too.
                return $response;
            }
        });
    })->create();
