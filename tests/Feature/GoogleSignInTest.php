<?php

namespace Tests\Feature;

use App\Models\ParticipantProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use RuntimeException;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use CreatesLegacyTables, CreatesStaffUsers, PreparesCertificates, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->prepareCertificateStorage();
        $this->training();
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    /** @param  array<string, mixed>  $raw */
    private function google(string $email, array $raw = ['email_verified' => true]): void
    {
        $user = (new GoogleUser)->setRaw($raw)->map(['email' => $email]);
        Socialite::shouldReceive('driver->user')->andReturn($user);
    }

    public function test_it_is_off_without_the_keys(): void
    {
        config(['services.google.client_id' => null]);

        $this->get(route('my-trainings.google'))->assertNotFound();
        $this->get(route('my-trainings.google.callback'))->assertNotFound();
        $this->get(route('my-trainings.login'))->assertInertia(fn ($page) => $page->where('google', false));
    }

    public function test_the_button_leads_to_google(): void
    {
        $target = $this->get(route('my-trainings.google'))->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/', (string) $target);
        $this->assertStringContainsString(urlencode(route('my-trainings.google.callback')), (string) $target);
    }

    public function test_a_new_participant_goes_to_the_profile_form_without_a_password(): void
    {
        $this->google('New.Person@Gmail.com');

        $this->get(route('my-trainings.google.callback'))->assertRedirect(route('my-trainings.profile'));

        $this->assertSame('new.person@gmail.com', session('participant_email'));
        $this->get(route('my-trainings.profile'))->assertOk();
        $this->assertNull(ParticipantProfile::passwordHash('new.person@gmail.com'));
    }

    public function test_an_existing_participant_gets_their_account_and_no_password_is_asked(): void
    {
        $this->participant(['email' => 'juan@example.ph']);
        $this->google('juan@example.ph');

        $this->get(route('my-trainings.google.callback'))->assertRedirect(route('my-trainings.index'));

        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->component('participant/Trainings')->has('registrations', 1));
        $this->get(route('my-trainings.section', 'account'))->assertOk();
    }

    public function test_an_existing_password_still_works_after_google(): void
    {
        ParticipantProfile::setPassword('juan@example.ph', 'a-sufficiently-long-password');
        $this->participant(['email' => 'juan@example.ph']);
        $this->google('juan@example.ph');

        $this->get(route('my-trainings.google.callback'));
        $this->get(route('my-trainings.index'))->assertOk();

        $this->assertSame('juan@example.ph', session('participant_email'));
    }

    public function test_an_unverified_or_over_long_address_is_refused(): void
    {
        foreach ([['a@example.ph', []], [str_repeat('a', 60) . '@gmail.com', ['email_verified' => true]]] as [$email, $raw]) {
            $this->google($email, $raw);

            $this->get(route('my-trainings.google.callback'))
                ->assertRedirect(route('my-trainings.login'))
                ->assertSessionHasErrors('google');
            $this->assertNull(session('participant_email'));
        }
    }

    public function test_cancelling_at_google_returns_to_log_in_with_a_message(): void
    {
        Socialite::shouldReceive('driver->user')->andThrow(new RuntimeException('access_denied'));

        $this->get(route('my-trainings.google.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('my-trainings.login'))
            ->assertSessionHasErrors('google');
    }

    public function test_signing_out_ends_the_no_password_allowance(): void
    {
        $this->participant(['email' => 'juan@example.ph']);
        $this->google('juan@example.ph');
        $this->get(route('my-trainings.google.callback'));

        $this->post(route('my-trainings.sign-out'));

        $this->assertNull(session('participant_google'));
        $this->assertNull(session('participant_email'));
    }

    public function test_google_replaces_whoever_was_logged_in(): void
    {
        ParticipantProfile::setPassword('a@example.ph', 'a-sufficiently-long-password');
        $this->withSession(['participant_email' => 'a@example.ph', 'participant_key' => ParticipantProfile::sessionKey('a@example.ph'), 'participant_reset' => true]);
        $this->google('b@example.ph');

        $this->get(route('my-trainings.google.callback'));

        $this->assertSame('b@example.ph', session('participant_email'));
        $this->assertNull(session('participant_reset'));
    }
}
