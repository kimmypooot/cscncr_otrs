<?php

namespace Tests\Feature;

use App\Mail\TrainingReminder;
use App\Models\Training;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

class TrainingReminderTest extends TestCase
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
        $this->createAuditLogTable();
        Mail::fake();
        // Wednesday evening in Manila, still Wednesday in UTC.
        $this->travelTo('2026-03-04 10:00:00');
    }

    private function starting(string $date, array $more = []): Training
    {
        return $this->training(['start_date' => $date, 'end_date' => $date] + $more);
    }

    public function test_confirmed_people_are_emailed_once_and_a_late_payer_is_picked_up(): void
    {
        $training = $this->starting('2026-03-05');
        $paid = $this->register($training);
        $this->register($training, ['status' => 'Promissory Note']);
        $pending = $this->register($training, ['status' => 'Pending']);
        $this->register($training, ['status' => 'Cancelled']);
        $moved = $this->register($training, ['training_start_date' => '2026-04-09', 'training_end_date' => '2026-04-09']);
        $hrd = $this->hrdAdmin();

        $this->actingAs($hrd)->post("/admin/trainings/{$training->id}/remind")->assertSessionHasNoErrors();
        Mail::assertSentCount(2);
        Mail::assertSent(TrainingReminder::class, fn ($m) => $m->hasTo($paid->email));
        $this->assertDatabaseHas('participant_notifications', ['participant_id' => $paid->id, 'title' => 'Your training starts soon']);
        $this->assertDatabaseMissing('participant_notifications', ['participant_id' => $moved->id]);
        Mail::assertNotSent(TrainingReminder::class, fn ($m) => $m->hasTo($moved->email));

        $this->assertSame(2, DB::table('email_logs')->where('sent', true)->count());

        $this->post("/admin/trainings/{$training->id}/remind");
        Mail::assertSentCount(2);
        $this->assertCount(0, app(ReminderService::class)->due($hrd));

        $pending->forceFill(['status' => 'Paid'])->save();
        $this->post("/admin/trainings/{$training->id}/remind");
        Mail::assertSentCount(3);
    }

    public function test_friday_covers_the_weekend_and_monday(): void
    {
        $this->travelTo('2026-03-06 01:00:00');

        foreach (['2026-03-06', '2026-03-07', '2026-03-09', '2026-03-10'] as $date) {
            $this->register($this->starting($date, ['name' => $date]));
        }

        $this->assertSame(['2026-03-07', '2026-03-09'], app(ReminderService::class)->due($this->hrdAdmin())->pluck('name')->all());
    }

    public function test_a_field_office_reminds_only_its_own_people(): void
    {
        $training = $this->starting('2026-03-05');
        $this->register($training, ['location' => 'DOH']);
        $theirs = $this->register($training, ['location' => 'MANILA']);

        $this->actingAs($this->fieldOffice('DOH'))->post("/admin/trainings/{$training->id}/remind");

        Mail::assertSentCount(1);
        Mail::assertNotSent(TrainingReminder::class, fn ($m) => $m->hasTo($theirs->email));
    }

    public function test_other_days_and_cancelled_trainings_are_refused(): void
    {
        $far = $this->starting('2026-03-20');
        $cancelled = $this->starting('2026-03-05', ['name' => 'Off', 'status_trng' => 'Cancelled']);

        foreach ([$far, $cancelled] as $training) {
            $this->register($training);
            $this->actingAs($this->hrdAdmin())->post("/admin/trainings/{$training->id}/remind")->assertSessionHasErrors('training');
        }

        Mail::assertNothingSent();
    }

    public function test_a_free_training_reminds_everyone_registered_and_the_email_renders(): void
    {
        $training = $this->starting('2026-03-05', ['fee' => '0']);
        $person = $this->register($training, ['status' => 'Pending']);

        $this->actingAs($this->hrdAdmin())->post("/admin/trainings/{$training->id}/remind");

        Mail::assertSentCount(1);
        (new TrainingReminder($person, $training))->assertSeeInHtml('bring your QR code');
    }

    public function test_a_postponed_training_is_reminded_again_and_a_run_listed_twice_is_not(): void
    {
        $training = $this->starting('2026-03-05');
        $person = $this->register($training);
        $twin = $this->starting('2026-03-05');
        $hrd = $this->hrdAdmin();
        $this->actingAs($hrd)->post("/admin/trainings/{$training->id}/remind");
        $this->post("/admin/trainings/{$twin->id}/remind");
        Mail::assertSentCount(1);

        $training->forceFill(['start_date' => '2026-03-12', 'end_date' => '2026-03-12'])->save();
        $person->forceFill(['training_start_date' => '2026-03-12', 'training_end_date' => '2026-03-12'])->save();
        $this->travelTo('2026-03-11 10:00:00');
        app(ReminderService::class)->send($training, $hrd); // The browser session has timed out by now.
        Mail::assertSentCount(2);
    }

    public function test_bad_addresses_do_not_hold_up_the_rest(): void
    {
        Mail::swap(new MailManager($this->app)); // The real mailer refuses a malformed address.
        config(['mail.default' => 'array']);
        $training = $this->starting('2026-03-05');

        foreach (range(1, 3) as $i) {
            $this->register($training, ['lname' => 'AAA' . $i, 'email' => 'not an address']);
        }
        $this->register($training, ['lname' => 'ZED']);
        $hrd = $this->hrdAdmin();

        $first = app(ReminderService::class)->send($training, $hrd);
        $second = app(ReminderService::class)->send($training, $hrd);

        $this->assertSame([0, 1], [$first['sent'], $first['left']]);
        $this->assertSame(1, $second['sent']);
    }

    public function test_it_stops_when_who_was_reminded_cannot_be_recorded(): void
    {
        $training = $this->starting('2026-03-05');
        $this->register($training);
        $this->register($training);
        DB::statement("CREATE TRIGGER no_audit BEFORE INSERT ON audit_log BEGIN SELECT RAISE(ABORT, 'full'); END");

        $this->actingAs($this->hrdAdmin())->post("/admin/trainings/{$training->id}/remind")->assertSessionHasErrors('training');
        Mail::assertSentCount(1);
    }
}
