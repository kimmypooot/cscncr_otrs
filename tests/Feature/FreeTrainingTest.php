<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\Participant;
use App\Models\Training;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** Nobody owes, or pays, for a training with no fee. The stored status stays Pending. */
class FreeTrainingTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();
        $this->createAuditLogTable();
        $this->travelTo('2026-03-03 08:00:00');
    }

    public function test_whoever_holds_a_slot_is_free_on_the_participants_page(): void
    {
        $run = $this->training(['fee' => '0']);
        $new = $this->register($run, ['lname' => 'A', 'status' => 'Pending']);
        $this->register($run, ['lname' => 'B', 'status' => 'Paid']);
        $this->register($run, ['lname' => 'C', 'status' => 'Cancelled']);
        $this->actingAs($this->hrdAdmin());
        $url = fn (array $query = []): string => route('participants.index', ['training' => $run, ...$query]);

        $this->get($url(['person' => $new->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts', ['All' => 3, 'Free' => 2, 'Not Qualified' => 0, 'Cancelled' => 1, 'Completed' => 0])
            ->where('summary.holding', 2)
            ->where('participants.data.0.status', 'Free')
            ->where('participants.data.1.status', 'Free')
            ->where('participants.data.2.status', 'Cancelled')
            ->where('person.status', 'Free')->where('person.free', true));
        $this->get($url(['status' => 'Free']))->assertInertia(fn (AssertableInertia $page) => $page->has('participants.data', 2));
        $this->get(route('participants.show', $new))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('participant.status', 'Free')->where('payment.free', true));
        $this->assertStringContainsString('Free', $this->get(route('participants.export', $run))->streamedContent());
        $this->assertSame('Pending', $new->refresh()->status);

        // A fee set later is owed again.
        $run->forceFill(['fee' => '1,000'])->save();
        $this->get($url())->assertInertia(fn (AssertableInertia $page) => $page->where('participants.data.0.status', 'Pending')->where('counts.Pending', 1));
    }

    public function test_the_zoom_link_reaches_everyone_and_the_payment_advisory_nobody(): void
    {
        $free = new Training;
        $free->fee = '0';
        $paid = new Training;
        $paid->fee = '1,000';

        $this->assertEqualsCanonicalizing(Participant::HOLDS_SLOT, EmailTemplate::findByKey('zoom')->recipients($free));
        $this->assertSame([], EmailTemplate::findByKey('advisory')->recipients($free));
        $this->assertSame(['Paid', 'Promissory Note'], EmailTemplate::findByKey('zoom')->recipients($paid));
        $this->assertSame(['Pending'], EmailTemplate::findByKey('advisory')->recipients($paid));
    }

    public function test_a_finished_free_training_is_suggested_completed(): void
    {
        $this->travelTo('2026-03-10 08:00:00');
        $this->register($this->training(['fee' => '0']), ['status' => 'Pending']);

        $this->assertSame(Training::CYCLE_COMPLETED, app(TrainingService::class)->statusSuggestions()->sole()['suggested']);
    }
}
