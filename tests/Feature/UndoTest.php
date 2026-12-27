<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\StaffUser;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

class UndoTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    private Training $course;

    private StaffUser $hrd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();
        $this->createAuditLogTable();
        $this->course = $this->training();
        $this->hrd = $this->hrdAdmin();
        $this->actingAs($this->hrd);
        $this->freezeSecond();
    }

    /** Marks people Completed and returns the key of the offered undo. */
    private function complete(Participant ...$people): ?string
    {
        $response = $this->post("/admin/trainings/{$this->course->id}/participants/training-status", [
            'ids' => array_map(fn (Participant $p) => $p->id, $people), 'status_training' => 'Completed',
        ])->assertSessionHasNoErrors();

        return $response->getSession()->get('inertia.flash_data')['toast']['undo'] ?? null;
    }

    private function undo(?string $token): string
    {
        return $this->post('/admin/undo', ['token' => $token])->getSession()->get('inertia.flash_data')['toast']['type'];
    }

    public function test_a_payment_is_put_back_and_both_steps_stay_in_the_log(): void
    {
        $person = $this->register($this->course, ['status' => 'Pending']);

        $token = $this->post("/admin/participants/{$person->id}/payment", ['status' => 'Cancelled'])
            ->assertSessionHasNoErrors()->getSession()->get('inertia.flash_data')['toast']['undo'];

        $this->assertSame('Cancelled', $person->refresh()->status);
        $this->assertSame('success', $this->undo($token));
        $this->assertSame('Pending', $person->refresh()->status);
        $this->assertSame(2, DB::table('audit_log')->where('action', 'PAYMENT_STATUS_CHANGED')->count());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'DECISION_UNDONE')->count());
        $this->assertSame('error', $this->undo($token), 'one use only');
    }

    public function test_undo_does_not_email_payment_confirmed_again(): void
    {
        Mail::fake();
        $this->travelTo('2026-02-25 03:00:00');
        $person = $this->register($this->course, ['status' => 'Paid']);
        $token = $this->post("/admin/participants/{$person->id}/payment", ['status' => 'Cancelled'])
            ->getSession()->get('inertia.flash_data')['toast']['undo'];

        $this->assertSame('success', $this->undo($token));
        $this->assertSame('Paid', $person->refresh()->status);
        Mail::assertNothingSent();
    }

    public function test_someone_who_withdrew_gets_no_undo(): void
    {
        $person = $this->register($this->course, ['status' => 'Cancelled']);
        DB::table('withdrawal_requests')->insert(['participant_id' => $person->id, 'reason' => 'x', 'status' => 'Approved', 'slot_returned' => true]);

        $toast = $this->post("/admin/participants/{$person->id}/payment", ['status' => 'Pending'])
            ->assertSessionHasNoErrors()->getSession()->get('inertia.flash_data')['toast'];

        $this->assertNull($toast['undo'] ?? null);
    }

    public function test_a_corrected_leading_zero_counts_as_a_change(): void
    {
        $person = $this->register($this->course, ['status' => 'Pending', 'orno' => '123456']);
        $token = $this->post("/admin/participants/{$person->id}/payment", ['status' => 'Cancelled', 'orno' => '123456'])
            ->getSession()->get('inertia.flash_data')['toast']['undo'];
        $person->refresh()->forceFill(['orno' => '0' . $person->orno])->save();

        $this->assertSame('error', $this->undo($token));
        $this->assertSame('Cancelled', $person->refresh()->status);
    }

    public function test_a_bulk_decision_returns_each_person_to_what_they_had(): void
    {
        $a = $this->register($this->course);
        $b = $this->register($this->course, ['status_training' => 'For Compliance']);
        $already = $this->register($this->course, ['status_training' => 'Completed']);

        $this->assertSame('success', $this->undo($this->complete($a, $b, $already)));
        $this->assertSame(['Not Completed', 'For Compliance', 'Completed'], [
            $a->refresh()->status_training, $b->refresh()->status_training, $already->refresh()->status_training,
        ]);
        $this->assertNull($this->complete($already), 'nothing changed, nothing to undo');
    }

    public function test_it_is_refused_when_late_when_someone_else_asks_or_after_a_change(): void
    {
        $a = $this->register($this->course);
        $b = $this->register($this->course);

        $token = $this->complete($a, $b);
        $b->refresh()->forceFill(['status_training' => 'For Compliance'])->save();
        $this->assertSame('error', $this->undo($token));
        $this->assertSame('Completed', $a->refresh()->status_training, 'all or nothing');

        $c = $this->register($this->course);
        $token = $this->complete($c);
        $this->travel(36)->seconds();
        $this->assertSame('error', $this->undo($token));

        $d = $this->register($this->course);
        $token = $this->complete($d);
        $this->actingAs($this->hrdAdmin(['username' => 'another.hrd']));
        $this->assertSame('error', $this->undo($token));
        $this->assertSame('Completed', $d->refresh()->status_training);
    }

    public function test_it_is_refused_once_a_certificate_was_issued(): void
    {
        $a = $this->register($this->course);
        $token = $this->complete($a);
        DB::table('issued_certificates')->insert([
            'type' => 'completion', 'participant_id' => $a->id, 'recipient_name' => 'X', 'token' => 'x', 'training_name' => 'X',
            'date_text' => 'X', 'mode' => 'X', 'venue' => 'X', 'issued_by' => 'X', 'issued_at' => now(),
        ]);

        $this->assertSame('error', $this->undo($token));
        $this->assertSame('Completed', $a->refresh()->status_training);
    }
}
