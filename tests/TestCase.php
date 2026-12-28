<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Not the live site's count, and not shared with tests running beside this one.
        config(['otrs.visits_dir' => storage_path('framework/testing/visits-' . getmypid())]);
        File::deleteDirectory(config('otrs.visits_dir'));
    }

    protected function tearDown(): void
    {
        if ($this->app !== null) {
            File::deleteDirectory(config('otrs.visits_dir'));
        }

        parent::tearDown();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Switching user inside one test keeps one session, which no real sign-in
     * does. AuthenticateSession would see the previous user's password hash and
     * sign the new one out, so drop it.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->app['session']->forget('password_hash_' . ($guard ?? config('auth.defaults.guard')));

        return parent::actingAs($user, $guard);
    }
}
