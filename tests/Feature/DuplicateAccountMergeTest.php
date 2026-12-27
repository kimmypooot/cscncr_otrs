<?php

namespace Tests\Feature;

use App\Models\AccountMerge;
use App\Models\AgencyRequest;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Services\DuplicateAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** The temporary page that puts a person's registrations under one email address. */
class DuplicateAccountMergeTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createAuditLogTable();
        $this->actingAs($this->hrdAdmin());
    }

    /** @param  array<string, mixed>  $person */
    private function registered(string $email, array $person = []): Participant
    {
        return $this->participant(['email' => $email, 'mobileno' => '09171234567', ...$person]);
    }

    /** @return list<array<string, mixed>> */
    private function found(): array
    {
        return app(DuplicateAccountService::class)->groups()->all();
    }

    /** @param  list<string>  $emails */
    private function merge(string $keep, array $emails, ?string $key = null)
    {
        return $this->post(route('duplicate-accounts.merge', $key ?? $this->found()[0]['key']), ['keep' => $keep, 'emails' => $emails]);
    }

    private function undo()
    {
        return $this->post(route('duplicate-accounts.undo', AccountMerge::query()->latest('id')->firstOrFail()));
    }

    // ------------------------------------------------------------- finding

    public function test_one_person_with_two_emails_is_found_however_the_name_and_number_are_typed(): void
    {
        $this->registered('juan@example.ph', ['lname' => 'Dela Peña']);
        $this->registered('juan.work@example.ph', ['fname' => 'JUAN ', 'lname' => 'DELA PENA', 'mobileno' => '+63 917 123 4567']);

        $this->get(route('duplicate-accounts.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('duplicate-accounts/Index')
            ->where('counts', ['likely' => 1, 'check' => 0])
            ->where('groups.data.0.likely', true)
            ->has('groups.data.0.accounts', 2)
            ->where('groups.data.0.keep', 'juan.work@example.ph'));
    }

    public function test_one_account_however_the_email_is_typed_is_not_a_duplicate(): void
    {
        $this->registered('juan@example.ph');
        $this->registered(' JUAN@example.ph', ['mname' => 'Dizon']);

        $this->assertSame([], $this->found());
    }

    public function test_the_same_name_alone_has_to_be_checked(): void
    {
        $this->registered('juan@example.ph');
        $this->registered('other@example.ph', ['mobileno' => '09998887777']);

        $this->assertFalse($this->found()[0]['likely']);
        $this->assertSame(['No mobile number or birthdate in common'], $this->found()[0]['warnings']);
    }

    public function test_a_different_middle_initial_has_to_be_checked(): void
    {
        $this->registered('juan@example.ph');
        $this->registered('other@example.ph', ['mname' => 'R']);

        $this->assertFalse($this->found()[0]['likely']);
    }

    public function test_a_typing_mistake_in_the_name_is_found_by_the_mobile_number_only(): void
    {
        $this->registered('juan@example.ph');
        $this->registered('juan2@example.ph', ['lname' => 'Santoss']);
        $this->registered('stranger@example.ph', ['lname' => 'Santosa', 'mobileno' => '09998887777']);

        $groups = $this->found();
        $this->assertCount(1, $groups);
        $this->assertSame(['juan2@example.ph', 'juan@example.ph'], array_column($groups[0]['accounts'], 'email'));
        $this->assertFalse($groups[0]['likely']);
    }

    public function test_colleagues_with_one_office_number_are_not_a_duplicate(): void
    {
        $this->registered('juan@example.ph');
        $this->registered('maria@example.ph', ['fname' => 'Maria', 'lname' => 'Reyes']);

        $this->assertSame([], $this->found());
    }

    // ------------------------------------------------------------- merging

    public function test_merging_moves_the_registrations_and_changes_nothing_else_on_them(): void
    {
        $old = $this->registered('old@example.ph', ['orno' => '123', 'proof_file' => 'x/y.pdf', 'mname' => 'Dizon']);
        $this->registered('new@example.ph');
        $before = $old->refresh()->getAttributes();

        $this->merge('new@example.ph', ['old@example.ph', 'new@example.ph'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([...$before, 'email' => 'new@example.ph'], $old->refresh()->getAttributes());
        $this->assertSame([], $this->found());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'ACCOUNTS_MERGED')->count());
    }

    public function test_a_colleague_on_a_shared_address_stays_with_the_account(): void
    {
        $mine = $this->registered('office@example.ph');
        $colleague = $this->registered('office@example.ph', ['fname' => 'Maria', 'lname' => 'Reyes']);
        $this->registered('juan@example.ph');
        ParticipantProfile::setPassword('office@example.ph', 'a long password');

        $this->merge('juan@example.ph', ['office@example.ph', 'juan@example.ph'])->assertSessionHasNoErrors();

        $this->assertSame('juan@example.ph', $mine->refresh()->email);
        $this->assertSame('office@example.ph', $colleague->refresh()->email);
        $this->assertNotNull(ParticipantProfile::passwordHash('office@example.ph'));
        $this->assertNull(ParticipantProfile::passwordHash('juan@example.ph'));
    }

    public function test_an_account_left_out_is_not_touched(): void
    {
        $this->registered('a@example.ph');
        $this->registered('b@example.ph');
        $third = $this->registered('c@example.ph');

        $this->merge('a@example.ph', ['a@example.ph', 'b@example.ph'])->assertSessionHasNoErrors();

        $this->assertSame('c@example.ph', $third->refresh()->email);
        $this->assertCount(2, $this->found()[0]['accounts']);
    }

    public function test_the_password_and_qr_code_follow_to_an_address_without_an_account(): void
    {
        $this->registered('old@example.ph');
        $this->registered('new@example.ph');
        ParticipantProfile::setPassword('old@example.ph', 'a long password');
        $id = ParticipantProfile::query()->value('id');
        AgencyRequest::query()->forceCreate(['email' => 'old@example.ph', 'requester_name' => 'Juan', 'agency' => 'DOH', 'title' => 'X',
            'start_date' => '2027-01-01', 'end_date' => '2027-01-02', 'venue' => 'Y', 'status' => 'pending']);

        $this->merge('new@example.ph', ['old@example.ph', 'new@example.ph'])->assertSessionHasNoErrors();

        $profile = ParticipantProfile::query()->sole();
        $this->assertSame([$id, 'new@example.ph'], [$profile->id, $profile->email]);
        $this->assertTrue(Hash::check('a long password', (string) $profile->password));
        $this->assertSame('new@example.ph', DB::table('agency_requests')->value('email'));
    }

    public function test_waitlist_places_and_reserved_slots_follow_and_come_back_on_undo(): void
    {
        $this->registered('old@example.ph');
        $this->registered('new@example.ph');
        $row = fn (int $training, string $email, ?string $by = null) => SlotRequest::query()->create(['training_id' => $training, 'email' => $email, 'name' => 'J', 'status' => 'waiting', 'invited_by' => $by]);
        $row(1, 'old@example.ph');
        // Both addresses are on this list: each stays.
        $row(2, 'old@example.ph');
        $row(2, 'new@example.ph');
        $row(3, 'colleague@example.ph', 'old@example.ph');
        $now = fn (): array => SlotRequest::query()->orderBy('id')->get()->map(fn (SlotRequest $r): array => [$r->email, $r->invited_by])->all();
        $before = $now();

        $this->merge('new@example.ph', ['old@example.ph', 'new@example.ph'])->assertSessionHasNoErrors();
        $this->assertSame([['new@example.ph', null], ['old@example.ph', null], ['new@example.ph', null], ['colleague@example.ph', 'new@example.ph']], $now());

        $this->undo()->assertSessionHasNoErrors();
        $this->assertSame($before, $now());
    }

    public function test_the_kept_account_keeps_its_details_and_only_its_blanks_are_filled(): void
    {
        $this->registered('old@example.ph');
        $this->registered('new@example.ph');
        ParticipantProfile::store('old@example.ph', ['birthdate' => '1990-05-06', 'agency_name' => 'Old agency']);
        ParticipantProfile::store('new@example.ph', ['agency_name' => 'New agency', 'birthdate' => '']);

        $this->merge('new@example.ph', ['old@example.ph', 'new@example.ph'])->assertSessionHasNoErrors();

        $this->assertEquals(['agency_name' => 'New agency', 'birthdate' => '1990-05-06'], ParticipantProfile::query()->sole()->data);
    }

    public function test_only_the_persons_own_addresses_are_accepted(): void
    {
        $this->registered('a@example.ph');
        $this->registered('b@example.ph');
        $this->registered('stranger@example.ph', ['fname' => 'Maria', 'lname' => 'Reyes']);

        $this->merge('stranger@example.ph', ['a@example.ph', 'b@example.ph'])->assertSessionHasErrors('emails');
        $this->merge('a@example.ph', ['a@example.ph', 'stranger@example.ph'])->assertSessionHasErrors('emails');
        $this->merge('a@example.ph', ['a@example.ph'])->assertSessionHasErrors('emails');

        $this->assertSame(0, AccountMerge::query()->count());
    }

    public function test_accounts_that_changed_since_the_page_was_opened_are_refused(): void
    {
        $this->registered('a@example.ph');
        $this->registered('b@example.ph');
        $key = $this->found()[0]['key'];
        $this->registered('c@example.ph');

        $this->merge('a@example.ph', ['a@example.ph', 'b@example.ph'], $key)->assertSessionHasErrors('emails');
    }

    // ------------------------------------------------------------- taking it back

    public function test_undo_puts_everything_back(): void
    {
        $old = $this->registered('Old@example.ph');
        $kept = $this->registered('new@example.ph');
        ParticipantProfile::store('old@example.ph', ['birthdate' => '1990-05-06']);
        ParticipantProfile::setPassword('old@example.ph', 'a long password');
        ParticipantProfile::store('new@example.ph', ['agency_name' => 'New agency']);
        $before = DB::table('participant_profiles')->where('email', 'old@example.ph')->first();

        $this->merge('new@example.ph', ['old@example.ph', 'new@example.ph'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString((string) $before->password, (string) DB::table('account_merges')->value('undo'));
        $this->undo()->assertSessionHasNoErrors();

        $this->assertSame('Old@example.ph', $old->refresh()->email);
        $this->assertSame('new@example.ph', $kept->refresh()->email);
        $this->assertEquals($before, DB::table('participant_profiles')->where('email', 'old@example.ph')->first());
        $this->assertSame(['agency_name' => 'New agency'], ParticipantProfile::query()->where('email', 'new@example.ph')->sole()->data);
        $this->assertCount(1, $this->found());

        $this->undo()->assertSessionHasErrors('undo');
    }

    public function test_undo_is_refused_once_the_email_was_changed_again(): void
    {
        $old = $this->registered('old@example.ph');
        $this->registered('new@example.ph');
        $this->merge('new@example.ph', ['old@example.ph', 'new@example.ph']);
        $old->refresh()->forceFill(['email' => 'third@example.ph'])->save();

        $this->undo()->assertSessionHasErrors('undo');

        $this->assertSame('third@example.ph', $old->refresh()->email);
    }

    public function test_different_people_are_not_listed_again_until_undone(): void
    {
        $this->registered('juan@example.ph');
        $other = $this->registered('other@example.ph', ['mobileno' => '09998887777']);

        $this->post(route('duplicate-accounts.keep-apart', $this->found()[0]['key']))->assertRedirect();

        $this->assertSame([], $this->found());
        $this->assertSame('other@example.ph', $other->refresh()->email);

        $this->undo()->assertSessionHasNoErrors();
        $this->assertCount(1, $this->found());
    }

    public function test_a_field_office_can_change_nothing(): void
    {
        $this->registered('a@example.ph', ['location' => 'DOH']);
        $this->registered('b@example.ph', ['location' => 'DOH']);
        $key = $this->found()[0]['key'];
        $this->actingAs($this->fieldOffice('DOH'));

        $this->merge('a@example.ph', ['a@example.ph', 'b@example.ph'], $key)->assertForbidden();
        $this->post(route('duplicate-accounts.keep-apart', $key))->assertForbidden();
        $this->post(route('duplicate-accounts.undo', 1))->assertForbidden();
        $this->assertSame(0, AccountMerge::query()->count());
    }
}
