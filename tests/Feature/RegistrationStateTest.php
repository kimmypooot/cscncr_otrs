<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Support\RegistrationState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** What a registration is waiting for, and which one the participant should act on first. */
class RegistrationStateTest extends TestCase
{
    use CreatesLegacyTables, CreatesStaffUsers, PreparesCertificates, RefreshDatabase;

    /** @param array<string,mixed> $attributes */
    #[DataProvider('states')]
    public function test_each_situation_has_one_state(array $attributes, bool $free, bool $upcoming, bool $canUpload, string $expected): void
    {
        $participant = (new Participant)->forceFill($attributes);

        $this->assertSame($expected, RegistrationState::of($participant, $free, $upcoming, $canUpload));
    }

    /** @return array<string,array<int,mixed>> */
    public static function states(): array
    {
        return [
            'cancelled wins'          => [['status' => 'Cancelled', 'proof_file' => 'a.pdf'], false, true, true, 'cancelled'],
            'not qualified'           => [['status' => 'Not Qualified'], true, true, false, 'not_qualified'],
            'paid and completed'      => [['status' => 'Paid', 'status_training' => 'Completed'], false, false, false, 'completed'],
            'paid, still to come'     => [['status' => 'Paid'], false, true, false, 'ready'],
            'free, never marked paid' => [['status' => 'Pending'], true, true, true, 'ready'],
            'paid, over'              => [['status' => 'Paid'], false, false, false, 'ended'],
            'receipt sent'            => [['status' => 'Pending', 'proof_file' => 'a.pdf'], false, true, true, 'checking'],
            'nothing sent'            => [['status' => 'Pending'], false, true, true, 'pay'],
            'promissory is not paid'  => [['status' => 'Promissory Note', 'status_training' => 'Completed'], false, false, true, 'pay'],
            'uploads closed'          => [['status' => 'Pending'], false, false, false, 'contact'],
        ];
    }

    public function test_the_next_step_is_the_earliest_thing_to_pay(): void
    {
        $rows = collect([
            ['id' => 1, 'state' => 'cancelled', 'starts' => '2027-01-01'],
            ['id' => 2, 'state' => 'ready', 'starts' => '2027-01-02'],
            ['id' => 5, 'state' => 'pay', 'starts' => null],
            ['id' => 3, 'state' => 'pay', 'starts' => '2027-03-01'],
            ['id' => 4, 'state' => 'pay', 'starts' => '2027-02-01'],
        ]);

        $this->assertSame(4, RegistrationState::next($rows));
        $this->assertNull(RegistrationState::next($rows->take(1)));
    }

    /** Pay, then contact, then ready, then checking. An old registration never asks for anything but payment. */
    public function test_the_next_step_follows_the_agreed_order(): void
    {
        $row = fn (int $id, string $state, bool $upcoming = true) => ['id' => $id, 'state' => $state, 'starts' => '2027-01-0' . $id, 'upcoming' => $upcoming];
        $rows = collect([$row(1, 'checking'), $row(2, 'ready'), $row(3, 'contact'), $row(4, 'pay')]);

        $this->assertSame(4, RegistrationState::next($rows));
        $this->assertSame(3, RegistrationState::next($rows->take(3)));
        $this->assertSame(2, RegistrationState::next($rows->take(2)));
        $this->assertSame(1, RegistrationState::next($rows->take(1)));
        $this->assertNull(RegistrationState::next(collect([$row(1, 'contact', false), $row(2, 'checking', false), $row(3, 'ended', false)])));
    }

    public function test_a_registration_whose_training_was_renamed_still_shows(): void
    {
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->participant(['training' => 'A name no training has', 'status' => 'Pending', 'status_training' => '']);
        ParticipantProfile::store('juan@example.ph', ['fname' => 'Juan', 'lname' => 'Santos']);
        ParticipantProfile::setPassword('juan@example.ph', 'a-sufficiently-long-password');

        $this->withSession(['participant_email' => 'juan@example.ph', 'participant_key' => ParticipantProfile::sessionKey('juan@example.ph')])
            ->get(route('my-trainings.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('registrations.0.state', 'contact')
                ->where('registrations.0.starts', '2026-03-02')
                ->where('registrations.0.ends', '2026-03-04'));
    }
}
