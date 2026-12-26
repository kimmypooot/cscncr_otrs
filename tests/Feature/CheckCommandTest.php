<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fails_and_says_what_to_fix_without_printing_a_secret(): void
    {
        config(['app.debug' => true, 'app.key' => 'base64:not-to-be-printed']);

        $this->artisan('otrs:check')
            ->expectsOutputToContain('Set APP_DEBUG=false')
            ->expectsOutputToContain('Has the participants table')
            ->doesntExpectOutputToContain('not-to-be-printed')
            ->assertFailed();
    }
}
