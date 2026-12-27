<?php

namespace Tests\Feature;

use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use App\Models\WithdrawalRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

class WithdrawalTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    private const DATES = ['training_start_date' => '2099-03-02', 'training_end_date' => '2099-03-04'];

    private Training $training;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();
        $this->createSystemSettingsTable();
        $this->createHrdDocumentsTable();
        $this->prepareCertificateStorage();
        Mail::fake();
        $this->training = $this->training2099();
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    private function training2099(array $extra = []): Training
    {
        return $this->training($extra + ['start_date' => '2099-03-02', 'end_date' => '2099-03-04', 'slots' => 5, 'status_trng' => 'Ongoing Registration']);
    }

    private function registered(array $extra = []): Participant
    {
        return $this->participant($extra + self::DATES + ['status' => 'Paid', 'status_training' => '']);
    }

    private function askAs(string $email, Participant $p, string $reason = 'I have a conflict.'): TestResponse
    {
        ParticipantProfile::setPassword($email, 'a-sufficiently-long-password');

        return $this->withSession(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)])
            ->post(route('my-trainings.withdraw', $p), ['reason' => $reason]);
    }

    /** A request already waiting. */
    private function waiting(array $extra = []): Participant
    {
        $p = $this->registered($extra);
        WithdrawalRequest::forceCreate(['participant_id' => $p->id, 'reason' => 'I have a conflict.']);

        return $p;
    }

    private function decide(Participant $p, string $decision, ?string $remark = null): TestResponse
    {
        return $this->post(route('participants.withdrawal', $p), ['decision' => $decision, 'remark' => $remark]);
    }

    private function slots(?Training $training = null): int
    {
        return (int) ($training ?? $this->training)->refresh()->slots;
    }

    public function test_a_participant_asks_and_keeps_the_slot_until_the_office_decides(): void
    {
        $p = $this->registered();

        $this->askAs('juan@example.ph', $p)->assertSessionHasNoErrors();
        $this->askAs('juan@example.ph', $p)->assertSessionHasErrors('reason');

        $this->assertSame(['Paid', 5, 1], [$p->refresh()->status, $this->slots(), WithdrawalRequest::query()->count()]);
        $this->get(route('my-trainings.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('registrations.0.withdrawing', true)
            ->where('registrations.0.canWithdraw', false)
            ->where('next', null));
    }

    public function test_only_ones_own_live_registration_that_has_not_begun(): void
    {
        $this->askAs('other@example.ph', $this->registered())->assertNotFound();
        $this->askAs('juan@example.ph', $this->registered(['status' => 'Cancelled']))->assertSessionHasErrors('reason');
        $this->askAs('juan@example.ph', $this->registered(['training_start_date' => now('Asia/Manila')->toDateString()]))->assertSessionHasErrors('reason');
        $this->askAs('juan@example.ph', $this->registered(), '')->assertSessionHasErrors('reason');

        $this->assertSame(0, WithdrawalRequest::query()->count());
    }

    public function test_approving_cancels_returns_one_slot_and_emails(): void
    {
        $p = $this->waiting();
        $this->actingAs($this->fieldOffice('DOH'));

        $this->decide($p, 'approve')->assertSessionHasNoErrors();
        $this->decide($p, 'approve')->assertSessionHasErrors('withdrawal');

        $this->assertSame(['Cancelled', 6], [$p->refresh()->status, $this->slots()]);
        $this->assertTrue(DB::table('audit_log')->where('action', 'WITHDRAWAL_APPROVED')->exists());
        Mail::assertSentCount(1);
        Mail::assertSent(ParticipantUpdate::class, fn (ParticipantUpdate $m): bool => $m->assertSeeInHtml('withdrawn')->hasTo('juan@example.ph'));
    }

    public function test_declining_needs_a_remark_and_changes_nothing(): void
    {
        $p = $this->waiting();
        $this->actingAs($this->hrdAdmin());

        $this->decide($p, 'decline')->assertSessionHasErrors('remark');
        $this->decide($p, 'decline', 'Meals are already ordered.')->assertSessionHasNoErrors();

        $this->assertSame(['Paid', 5], [$p->refresh()->status, $this->slots()]);
        Mail::assertSent(ParticipantUpdate::class, fn (ParticipantUpdate $m): bool => (bool) $m->assertSeeInHtml('Meals are already ordered.'));
    }

    public function test_another_office_cannot_decide(): void
    {
        $p = $this->waiting();

        $this->actingAs($this->fieldOffice('MANILA'));
        $this->decide($p, 'approve')->assertForbidden();

        $this->assertSame('Paid', $p->refresh()->status);
    }

    public function test_a_returned_slot_is_not_returned_again(): void
    {
        $this->actingAs($this->hrdAdmin());
        $other = $this->training2099(['name' => 'Another Course']);
        [$deleted, $moved] = [$this->waiting(), $this->waiting(['fname' => 'Ana'])];
        $this->decide($deleted, 'approve');
        $this->decide($moved, 'approve');
        $this->assertSame(7, $this->slots());

        $this->delete(route('participants.destroy', $deleted));
        $this->post(route('participants.transfer'), ['participant_ids' => [$moved->id], 'training_id' => $other->id])->assertSessionHasNoErrors();

        $this->assertSame('Another Course', $moved->refresh()->training);
        $this->assertSame([7, 5], [$this->slots(), $this->slots($other)]);
    }

    public function test_coming_back_takes_a_slot_again_unless_the_training_is_full(): void
    {
        $this->actingAs($this->hrdAdmin());
        $p = $this->waiting();
        $this->decide($p, 'approve');

        $this->training->forceFill(['slots' => 0])->save();
        $this->post(route('participants.payment', $p), ['status' => 'Paid'])->assertSessionHasErrors('status');
        $this->assertSame('Cancelled', $p->refresh()->status);

        $this->training->forceFill(['slots' => 6])->save();
        $this->post(route('participants.payment', $p), ['status' => 'Paid'])->assertSessionHasNoErrors();
        $this->post(route('participants.payment', $p), ['status' => 'Pending'])->assertSessionHasNoErrors();
        $this->assertSame(5, $this->slots());

        $this->delete(route('participants.destroy', $p));
        $this->assertSame(6, $this->slots());
    }

    public function test_staff_see_who_is_waiting_in_their_own_office_only(): void
    {
        $p = $this->waiting();
        $this->registered(['fname' => 'Ana']);

        $this->actingAs($this->fieldOffice('DOH'))->get(route('participants.index', ['training' => $this->training, 'person' => $p->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('person.withdrawal.reason', 'I have a conflict.')
                ->where('participants.data', fn ($rows) => $rows->where('withdrawing', true)->pluck('id')->all() === [$p->id]));
        $this->get('/admin/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('withdrawals.count', 1)
            ->where('withdrawals.oldest', route('participants.index', ['training' => $this->training, 'person' => $p->id])));

        $this->actingAs($this->fieldOffice('MANILA'))->get('/admin/dashboard')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('withdrawals', ['count' => 0, 'oldest' => null]));
    }
}
