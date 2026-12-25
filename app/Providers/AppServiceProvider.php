<?php

namespace App\Providers;

use App\Models\StaffUser;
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
        Event::listen(function (Login $event): void {
            $user = $event->user;

            if ($user instanceof StaffUser) {
                AuditLog::record(
                    'LOGIN_SUCCESS',
                    'user',
                    $user->id,
                    detail: $user->isHrdAdmin() ? 'HRD/Superadmin login' : 'Field-office login (' . $user->type . ')',
                    actor: $user->username,
                );
            }
        });

        Event::listen(fn (Failed $event) => AuditLog::record(
            'LOGIN_FAILED',
            'user',
            $event->user?->getAuthIdentifier(),
            detail: $event->user ? 'Wrong password' : 'No such username',
            actor: (string) ($event->credentials['username'] ?? ''),
        ));

        Event::listen(function (Logout $event): void {
            if ($event->user instanceof StaffUser) {
                AuditLog::record('LOGOUT', 'user', $event->user->id, actor: $event->user->username);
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
