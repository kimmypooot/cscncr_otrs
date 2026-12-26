<?php

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    private function assertProtected(TestResponse $response): void
    {
        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_every_page_carries_them_error_pages_included(): void
    {
        $this->assertProtected($this->get('/verify')->assertOk());
        $this->assertProtected($this->get('/no-such-page')->assertNotFound());
    }

    public function test_https_is_required_only_once_it_is_in_use(): void
    {
        $this->get('http://localhost/verify')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/verify')->assertHeader('Strict-Transport-Security', 'max-age=2592000');
    }
}
