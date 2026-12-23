<?php

namespace App\Providers;

use App\Services\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->auditSignIns();
    }

    /** The same entries the legacy login and logout pages write. */
    private function auditSignIns(): void
    {
        Event::listen(fn (Login $event) => AuditLog::record(
            'LOGIN_SUCCESS',
            'user',
            $event->user->getAuthIdentifier(),
            detail: $event->user->isHrdAdmin() ? 'HRD/Superadmin login' : 'Field-office login (' . $event->user->type . ')',
            actor: $event->user->username,
        ));

        Event::listen(fn (Failed $event) => AuditLog::record(
            'LOGIN_FAILED',
            'user',
            $event->user?->getAuthIdentifier(),
            detail: $event->user ? 'Wrong password' : 'No such username',
            actor: (string) ($event->credentials['username'] ?? ''),
        ));

        Event::listen(function (Logout $event): void {
            if ($event->user !== null) {
                AuditLog::record('LOGOUT', 'user', $event->user->getAuthIdentifier(), actor: $event->user->username);
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
