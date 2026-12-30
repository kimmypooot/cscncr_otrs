<?php

namespace Tests\Feature;

use App\Enums\CertificateType;
use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use App\Models\ParticipantNotification;
use App\Models\ParticipantProfile;
use App\Models\StaffUser;
use App\Models\Training;
use App\Services\CertificateService;
use App\Services\ParticipantService;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** The bell in a participant's account. */
class ParticipantNotificationTest extends TestCase
{
    use CreatesLegacyTables, CreatesStaffUsers, PreparesCertificates, RefreshDatabase;

    private const AHEAD = ['training_start_date' => '2099-03-02', 'training_end_date' => '2099-03-04'];

    private const RUN = ['start_date' => '2099-03-02', 'end_date' => '2099-03-04', 'deadline' => '2099-02-20'];

    private StaffUser $hrd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->prepareCertificateStorage();
        Mail::fake();
        $this->hrd = $this->hrdAdmin();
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

    private function people(): ParticipantService
    {
        return app(ParticipantService::class);
    }

    /** @return list<string> Oldest first. */
    private function titles(Participant $p): array
    {
        return array_values(ParticipantNotification::query()->where('participant_id', $p->id)->orderBy('id')->pluck('title')->all());
    }

    /** @param  array<string, mixed>  $changes */
    private function edit(Training $training, array $changes): void
    {
        $fields = ['name', 'location', 'mode', 'link', 'fee', 'level', 'slots', 'status_trng', 'special_event', 'allow_late_registration', 'target', 'description', 'pillar'];
        $now = $training->refresh()->only($fields);
        app(TrainingService::class)->update($training, [
            ...$now,
            'start_date' => $training->start_date?->toDateString(),
            'end_date'   => $training->end_date?->toDateString(),
            'deadline'   => $training->deadline?->toDateString(),
            ...$changes,
        ], $this->hrd);
    }

    public function test_the_bell_shows_the_account_its_own_news_only(): void
    {
        $mine = $this->participant(['email' => ' Juan@Example.ph']);
        $other = $this->participant(['email' => 'other@example.ph']);
        ParticipantNotification::tell($mine->id, 'Older', 'Course', 'One');
        ParticipantNotification::tell($mine->id, 'Newer', 'Course', 'Two');
        ParticipantNotification::tell($other->id, 'Private', 'Course', 'Three');
        $this->signIn();

        $this->get(route('my-trainings.section', 'account'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('notifications.unread', 2)
            ->has('notifications.items', 2)
            ->where('notifications.items.0.title', 'Newer')
            ->where('notifications.items.0.unread', true));
    }

    public function test_nobody_signed_in_gets_no_bell(): void
    {
        $this->get(route('my-trainings.login'))->assertInertia(fn (AssertableInertia $page) => $page->where('notifications', null));
        $this->post(route('my-trainings.notifications.read'), ['upto' => 99])->assertRedirect(route('my-trainings.index'));
    }

    public function test_opening_it_marks_only_what_it_showed_and_only_ones_own(): void
    {
        $mine = $this->participant();
        $other = $this->participant(['email' => 'other@example.ph']);
        ParticipantNotification::tell($other->id, 'Theirs', 'Course', '');
        ParticipantNotification::tell($mine->id, 'Shown', 'Course', '');
        $shown = ParticipantNotification::query()->max('id');
        ParticipantNotification::tell($mine->id, 'Came since', 'Course', '');
        $this->signIn();

        $this->from(route('my-trainings.section', 'account'))
            ->post(route('my-trainings.notifications.read'), ['upto' => $shown])
            ->assertRedirect(route('my-trainings.section', 'account'));

        $this->assertSame(['Shown'], ParticipantNotification::query()->whereNotNull('read_at')->pluck('title')->all());
    }

    public function test_payment_decisions_are_told_once_and_not_for_old_trainings(): void
    {
        $p = $this->participant(self::AHEAD + ['status' => 'Pending']);
        $old = $this->participant(['status' => 'Pending', 'training_start_date' => '2020-01-01', 'training_end_date' => '2020-01-02']);

        foreach (['Promissory Note', 'Paid', 'Paid', 'Cancelled'] as $status) {
            $this->people()->recordPayment($p, $status, '4821', '', '', $this->hrd);
        }
        $this->people()->recordPayment($old, 'Paid', '1', '', '', $this->hrd);

        $this->assertSame([ParticipantNotification::REGISTRATION, ParticipantUpdate::PAID, ParticipantNotification::REGISTRATION], $this->titles($p));
        $this->assertStringContainsString('4821', ParticipantNotification::query()->where('title', ParticipantUpdate::PAID)->value('text'));
        $this->assertSame([], $this->titles($old));
    }

    public function test_an_undone_decision_takes_its_news_back(): void
    {
        $p = $this->participant(self::AHEAD + ['status' => 'Pending']);
        ParticipantNotification::tell($p->id, 'Something else', 'Course', '');
        $this->actingAs($this->hrd);

        $token = $this->post(route('participants.payment', $p), ['status' => 'Paid', 'orno' => '77'])
            ->assertSessionHasNoErrors()->getSession()->get('inertia.flash_data')['toast']['undo'];
        $this->assertSame(['Something else', ParticipantUpdate::PAID], $this->titles($p));

        $this->post(route('undo'), ['token' => $token]);

        $this->assertSame('Pending', $p->refresh()->status);
        $this->assertSame(['Something else'], $this->titles($p));
    }

    public function test_marking_rescheduling_and_transferring_are_told(): void
    {
        $training = $this->training(self::RUN);
        $target = $this->training(self::RUN + ['name' => 'Another Course']);
        $p = $this->participant(self::AHEAD + ['status_training' => '']);
        $one = fn () => Participant::query()->whereKey($p->id);

        $this->people()->setTrainingStatuses($one(), 'Completed', $training, $this->hrd);
        $this->people()->setTrainingStatus($p->refresh(), 'Completed', $this->hrd);
        $this->people()->reschedule($one(), '2099-04-01', '2099-04-02', $training, $this->hrd);
        $this->people()->transfer([$p->id], $target->id, $this->hrd);

        $this->assertSame([ParticipantNotification::RECORD, 'New training dates', 'You were moved to another training'], $this->titles($p));
        $this->assertSame('Another Course', ParticipantNotification::query()->latest('id')->value('training'));
    }

    public function test_changes_to_a_training_are_told_to_those_still_in_it(): void
    {
        $training = $this->training(self::RUN + ['status_trng' => Training::CYCLE_ONGOING_REGISTRATION]);
        $in = $this->participant(self::AHEAD + ['status' => 'Pending']);
        $out = $this->participant(self::AHEAD + ['status' => 'Cancelled']);

        $this->edit($training, ['slots' => 9, 'description' => 'New words']);
        $this->assertSame([], $this->titles($in), 'nothing they need to know');

        $this->edit($training, ['location' => 'Quezon City']);
        $this->edit($training, ['status_trng' => Training::CYCLE_SCHEDULED]);
        $this->edit($training, ['status_trng' => Training::CYCLE_ACCEPTING_PAYMENTS]);
        $this->edit($training, ['status_trng' => Training::CYCLE_CANCELLED]);

        $this->assertSame(['Training details changed', 'Training postponed', 'Training details changed', 'Training cancelled'], $this->titles($in));
        $this->assertSame(['Venue: Quezon City', 'This training will push through.'], ParticipantNotification::query()->where('title', 'Training details changed')->orderBy('id')->pluck('text')->all());
        $this->assertSame([], $this->titles($out));
    }

    public function test_a_correction_to_a_training_that_is_over_tells_nobody(): void
    {
        $training = $this->training(['start_date' => '2020-01-01', 'end_date' => '2020-01-02']);
        $p = $this->participant(['training_start_date' => '2020-01-01', 'training_end_date' => '2020-01-02']);

        $this->edit($training, ['location' => 'Quezon City']);

        $this->assertSame([], $this->titles($p));
    }

    public function test_a_new_certificate_is_told_once_and_opens_the_certificates_page(): void
    {
        $this->setUpOffice();
        $this->training();
        $p = $this->participant();

        foreach ([1, 2] as $_) {
            app(CertificateService::class)->issueFor($p, CertificateType::Completion, 'Zoom', 24, 'Technical', $this->hrd);
        }

        $this->assertSame(['Certificate ready'], $this->titles($p));
        $this->assertSame('certificates', ParticipantNotification::query()->value('page'));
    }

    public function test_deleting_a_registration_deletes_its_news(): void
    {
        $this->training();
        $p = $this->participant();
        ParticipantNotification::tell($p->id, 'Old', 'Course', '');

        $this->people()->delete($p, $this->hrd);

        $this->assertDatabaseCount('participant_notifications', 0);
    }

    public function test_staff_can_go_on_when_the_news_cannot_be_saved(): void
    {
        $p = $this->participant(self::AHEAD + ['status' => 'Pending']);
        Schema::drop('participant_notifications');

        $this->people()->recordPayment($p, 'Paid', '1', '', '', $this->hrd);

        $this->assertSame('Paid', $p->refresh()->status);
    }
}
