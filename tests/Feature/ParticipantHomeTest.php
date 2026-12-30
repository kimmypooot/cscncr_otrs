<?php

namespace Tests\Feature;

use App\Models\ParticipantProfile;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** My Trainings and My Account, the participant's own pages. */
class ParticipantHomeTest extends TestCase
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
        $this->training(['status_trng' => Training::CYCLE_ONGOING_REGISTRATION]);
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    private function signIn(string $email = 'juan@example.ph'): void
    {
        ParticipantProfile::setPassword($email, 'a-sufficiently-long-password');
        $this->withSession(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)]);
    }

    public function test_home_shows_the_registrations_and_the_next_step(): void
    {
        $toPay = $this->participant(['status' => 'Pending', 'status_training' => '']);
        $cancelled = $this->participant(['status' => 'Cancelled']);
        $this->participant(['email' => 'other@example.ph', 'status' => 'Pending']);
        $this->signIn();

        $this->get(route('my-trainings.index', ['upload' => $toPay->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('participant/Trainings')
            ->has('registrations', 2)
            ->where('registrations.0.id', $cancelled->id)
            ->where('registrations.0.state', 'cancelled')
            ->where('registrations.1.state', 'pay')
            ->where('next', $toPay->id)
            ->where('upload', $toPay->id)
            ->where('received', null));
    }

    public function test_the_online_link_goes_only_to_those_paid_free_or_on_a_promissory_note(): void
    {
        $dates = [
            'start_date' => now('Asia/Manila')->toDateString(),
            'end_date'   => now('Asia/Manila')->addDay()->toDateString(),
            'link'       => 'https://zoom.us/j/1',
        ];
        $training = Training::query()->firstOrFail();
        $training->forceFill($dates)->save();
        $mine = $this->participant(['training_start_date' => $dates['start_date'], 'training_end_date' => $dates['end_date']]);
        $this->signIn();

        $sees = function (string $status, ?string $link) use ($mine): void {
            $mine->forceFill(['status' => $status])->save();
            $this->get(route('my-trainings.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('registrations.0.joinLink', $link));
        };

        $sees('Paid', $dates['link']);
        $sees('Promissory Note', $dates['link']);
        $sees('Pending', null);
        $sees('Cancelled', null);

        $training->forceFill(['fee' => '0'])->save();
        $sees('Pending', $dates['link']);
        $sees('Cancelled', null);
        $sees('Not Qualified', null);

        // Older rows hold '.' for no link.
        $training->forceFill(['link' => '.'])->save();
        $sees('Paid', null);

        // Over.
        $training->forceFill(['link' => $dates['link']])->save();
        $this->travel(3)->days();
        $sees('Paid', null);
    }

    public function test_old_links_still_arrive(): void
    {
        $this->get('/participant/my-trainings/trainings?upload=5')->assertRedirect(route('my-trainings.index', ['upload' => 5]));
        $this->get('/participant/my-trainings/qr-code')->assertRedirect(route('my-trainings.section', 'account'));
        $this->get(route('my-trainings.section', 'account'))->assertRedirect(route('my-trainings.index'));
    }

    public function test_after_sending_a_receipt_home_says_which(): void
    {
        $mine = $this->participant(['status' => 'Pending', 'status_training' => '']);
        $this->signIn();

        try {
            $this->post(route('my-trainings.proof', $mine->id), [
                'proof_file' => UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%%EOF"),
                'consent'    => true,
            ])->assertSessionHasNoErrors()->assertRedirect(route('my-trainings.index'));

            $this->get(route('my-trainings.index'))->assertInertia(fn (AssertableInertia $page) => $page
                ->where('received', $mine->id)
                ->where('next', null)
                ->where('registrations.0.state', 'checking'));
        } finally {
            File::deleteDirectory($this->root);
        }
    }

    public function test_the_account_page_does_not_send_home_address_or_food_restrictions(): void
    {
        $this->participant(['home_address' => 'A PRIVATE STREET', 'food_restrictions' => 'NO PORK', 'mobileno' => '09000000000', 'positiontitle' => 'CLERK']);
        $this->signIn();

        $this->get(route('my-trainings.section', 'account'))
            ->assertDontSee('A PRIVATE STREET')
            ->assertDontSee('NO PORK')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('participant/Account')
                ->missing('registrations')
                ->where('values', [
                    'mobileno'      => '09000000000',
                    'agency_name'   => 'Department of Health',
                    'positiontitle' => 'CLERK',
                    'office'        => 'CSC FO-Department of Health (DOH)',
                ]));
    }

    public function test_home_opens_when_a_training_has_no_dates(): void
    {
        $this->participant(['status' => 'Pending', 'date_training' => '', 'training_start_date' => null, 'training_end_date' => null]);
        $this->signIn();

        $this->get(route('my-trainings.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('registrations.0.starts', null)
            ->where('registrations.0.ends', null)
            // Nobody can say it is over.
            ->where('registrations.0.upcoming', true));
    }

    public function test_the_login_page_has_its_own_address(): void
    {
        $this->assertSame('/participant/login', route('my-trainings.login', absolute: false));
        $this->get('/participant/login')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/ParticipantLogin')->where('mode', 'login'));

        // Emails already sent lead to My Trainings. A message for the login page survives the extra step.
        $this->withSession(['status' => 'kept', '_flash' => ['old' => [], 'new' => ['status']]])
            ->get(route('my-trainings.index'))->assertRedirect('/participant/login')->assertSessionHas('status', 'kept');

        $this->signIn();
        $this->participant();
        $this->get('/participant/login')->assertRedirect(route('my-trainings.index'));
    }

    /** On a shared computer, Back after Log out must not bring the last person's pages back. */
    public function test_login_pages_make_earlier_pages_unreadable(): void
    {
        $this->signIn();
        $this->participant();
        $this->assertTrue($this->get(route('my-trainings.index'))->inertiaPage()['encryptHistory'] ?? false);

        $this->post(route('my-trainings.sign-out'))->assertRedirect(route('my-trainings.login'));
        $this->assertTrue($this->get(route('my-trainings.login'))->inertiaPage()['clearHistory'] ?? false);
        $this->assertTrue($this->get('/login')->inertiaPage()['clearHistory'] ?? false);
    }

    public function test_an_unticked_agreement_is_named_in_plain_words(): void
    {
        $open = $this->training(['status' => 'Active', 'start_date' => '2099-03-02', 'end_date' => '2099-03-03', 'deadline' => '2099-02-20']);
        $this->participant();
        $this->signIn();

        $this->post(route('registration.store', $open), [])->assertSessionHasErrors([
            'radioPersonal' => 'Consent to the use of your personal data is required to register.',
            'radioCharge'   => 'Agreement to the payment terms is required to register.',
            'radioCert'     => 'Agreement to the certificate terms is required to register.',
        ]);
    }

    public function test_offered_trainings_marks_the_ones_already_registered(): void
    {
        $open = ['status' => 'Active', 'start_date' => '2099-03-02', 'end_date' => '2099-03-03', 'deadline' => '2099-02-20'];
        $dates = ['training_start_date' => '2099-03-02', 'training_end_date' => '2099-03-03'];
        $registered = $this->training($open + ['name' => 'Course One']);
        $cancelled = $this->training($open + ['name' => 'Course Two']);
        $this->training($open + ['name' => 'Course Three']);
        $this->participant($dates + ['training' => 'Course One', 'status' => 'Pending']);
        $this->participant($dates + ['training' => 'Course Two', 'status' => 'Cancelled']);
        $this->participant($dates + ['training' => 'Course Three', 'email' => 'other@example.ph']);
        $this->participant(['training' => 'A name no training has']);
        $this->signIn();

        $this->assertNotSame($registered->id, $cancelled->id);
        $this->get(route('my-trainings.offered'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('participant/Offered')
            ->has('register', 3)
            ->where('registeredIds', [$registered->id]));
    }
}
