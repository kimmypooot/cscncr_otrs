<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\StaffUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** The notice staff see when one person seems to have two accounts. */
class DuplicateAccountTest extends TestCase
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
        $this->createCollectingOfficerTable();
    }

    /** @param  array<string, mixed>  $person */
    private function registered(string $email, array $person = [], string $birthdate = '1990-05-06'): Participant
    {
        ParticipantProfile::store($email, ['birthdate' => $birthdate]);

        return $this->participant(['email' => $email, ...$person]);
    }

    private function assertNotice(array $expected, Participant $participant, ?StaffUser $as = null): void
    {
        $this->actingAs($as ?? $this->hrdAdmin())->get(route('participants.show', $participant))->assertOk()
            ->assertInertia(fn ($page) => $page->where('duplicates', $expected));
    }

    public function test_hrd_sees_the_other_email_however_the_name_is_typed(): void
    {
        $first = $this->registered('juan@example.ph');
        $this->registered('juan.work@example.ph', ['fname' => ' JUAN', 'lname' => 'SANTOS ', 'mname' => '']);

        $this->assertNotice(['emails' => ['juan.work@example.ph'], 'hidden' => 0], $first);
    }

    public function test_an_account_with_no_registration_yet_counts_for_hrd(): void
    {
        $first = $this->registered('juan@example.ph');
        ParticipantProfile::store('new@example.ph', ['fname' => 'Juan', 'lname' => 'Santos', 'birthdate' => '1990-05-06']);

        $this->assertNotice(['emails' => ['new@example.ph'], 'hidden' => 0], $first);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function others(): array
    {
        return [
            'another birthdate'  => [[], '1991-05-06'],
            'another first name' => [['fname' => 'Pedro'], '1990-05-06'],
            'another last name'  => [['lname' => 'Reyes'], '1990-05-06'],
        ];
    }

    /** @param  array<string, string>  $person */
    #[DataProvider('others')]
    public function test_somebody_else_is_not_a_duplicate(array $person, string $birthdate): void
    {
        $first = $this->registered('juan@example.ph');
        $this->registered('other@example.ph', $person, $birthdate);

        $this->assertNotice(['emails' => [], 'hidden' => 0], $first);
    }

    public function test_nothing_is_said_without_a_saved_birthdate(): void
    {
        $first = $this->participant(['email' => 'juan@example.ph']);
        $this->registered('other@example.ph');

        $this->assertNotice(['emails' => [], 'hidden' => 0], $first);
    }

    public function test_a_shared_email_does_not_lend_its_birthdate_to_the_others_on_it(): void
    {
        $colleague = $this->participant(['email' => 'office@example.ph', 'fname' => 'Juan']);
        $this->registered('office@example.ph', ['fname' => 'Pedro']);
        $this->registered('juan@example.ph');

        $this->assertNotice(['emails' => [], 'hidden' => 0], $colleague);
    }

    public function test_a_field_office_sees_the_email_only_of_its_own_participant(): void
    {
        $first = $this->registered('juan@example.ph', ['location' => 'DOH']);
        $this->registered('manila@example.ph', ['location' => 'MANILA']);
        $this->registered('doh@example.ph', ['location' => 'DOH']);
        $doh = $this->fieldOffice('DOH');

        $this->assertNotice(['emails' => ['doh@example.ph'], 'hidden' => 1], $first, $doh);
        $this->assertStringNotContainsString('manila@example.ph', (string) $this->get(route('participants.show', $first))->getContent());
    }
}
