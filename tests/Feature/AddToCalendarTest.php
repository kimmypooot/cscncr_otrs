<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** The calendar file and Google Calendar link for a participant's own registration. */
class AddToCalendarTest extends TestCase
{
    use CreatesLegacyTables, CreatesStaffUsers, MakesRegistrations, RefreshDatabase;

    private const DATES = ['start_date' => '2027-01-30', 'end_date' => '2027-02-01'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-05 09:00:00');
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
    }

    private function signIn(Participant $participant): void
    {
        ParticipantProfile::setPassword($participant->email, 'a-sufficiently-long-password');
        $this->withSession(['participant_email' => $participant->email, 'participant_key' => ParticipantProfile::sessionKey($participant->email)]);
    }

    /** The file as a calendar reads it: folded lines joined again. */
    private function calendar(Participant $participant): string
    {
        $response = $this->get(route('my-trainings.calendar', $participant->id))->assertOk();
        $this->assertStringStartsWith('text/calendar', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        foreach (explode("\r\n", (string) $response->getContent()) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }

        return str_replace("\r\n ", '', (string) $response->getContent());
    }

    public function test_the_file_covers_every_day_and_leaves_out_private_details(): void
    {
        $training = $this->training(self::DATES + [
            'name'     => 'Ethics, Values; and Accountability for Señior Officers of the National Capital Region ñññññññ',
            'location' => "CSC NCR\nQuezon City",
            'link'     => 'https://zoom.us/j/secret',
        ]);
        $mine = $this->register($training);
        $this->signIn($mine);

        $file = $this->calendar($mine);

        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270130\r\n", $file);
        // The end is the day after the last one.
        $this->assertStringContainsString("DTEND;VALUE=DATE:20270202\r\n", $file);
        $this->assertStringContainsString('SUMMARY:Ethics\, Values\; and Accountability for Señior Officers of the National Capital Region ñññññññ' . "\r\n", $file);
        $this->assertStringContainsString('LOCATION:CSC NCR\nQuezon City' . "\r\n", $file);
        $this->assertStringNotContainsString('zoom.us', $file);
        $this->assertStringNotContainsString($mine->email, $file);
        $this->assertStringNotContainsString('SANTOS', $file);
    }

    public function test_the_google_link_has_the_same_days_and_no_online_link(): void
    {
        $mine = $this->register($this->training(self::DATES + ['link' => 'https://zoom.us/j/secret']));
        $this->signIn($mine);

        $this->get(route('my-trainings.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('registrations.0.googleCalendar', function (string $link): bool {
                parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

                return str_starts_with($link, 'https://calendar.google.com/')
                    && $query['text'] === 'Records Management Course'
                    && $query['dates'] === '20270130/20270202'
                    && ! str_contains($link, 'zoom');
            }));
    }

    /** @param array<string,mixed> $registration */
    #[TestWith([['status' => 'Cancelled']])]
    #[TestWith([['status' => 'Not Qualified']])]
    #[TestWith([['training_start_date' => null, 'training_end_date' => null]])]
    #[TestWith([['training_start_date' => '2026-12-01', 'training_end_date' => '2026-12-02']])]
    public function test_nothing_is_offered_when_there_is_nothing_to_attend(array $registration): void
    {
        $mine = $this->register($this->training(self::DATES), $registration);
        $this->signIn($mine);

        $this->get(route('my-trainings.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('registrations.0.googleCalendar', null));
        $this->get(route('my-trainings.calendar', $mine->id))->assertNotFound();
    }

    public function test_a_cancelled_training_is_not_offered(): void
    {
        $mine = $this->register($this->training(self::DATES + ['status_trng' => Training::CYCLE_CANCELLED]));
        $this->signIn($mine);

        $this->get(route('my-trainings.calendar', $mine->id))->assertNotFound();
    }

    public function test_only_the_owner_gets_the_file(): void
    {
        $training = $this->training(self::DATES);
        $theirs = $this->register($training);

        $this->get(route('my-trainings.calendar', $theirs->id))->assertRedirect(route('my-trainings.index'));

        $this->signIn($this->register($training));
        $this->get(route('my-trainings.calendar', $theirs->id))->assertNotFound();
    }
}
