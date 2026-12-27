<?php

namespace Tests\Feature;

use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use App\Models\Training;
use App\Services\SupervisoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** The tabs of a training's participants page. */
class RosterTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    private Training $run;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();
        $this->createAuditLogTable();
        // Day 2 of 3.
        $this->travelTo(now('Asia/Manila')->setDate(2026, 3, 3)->setTime(8, 5));
        $this->run = $this->training();
    }

    /** @param  array<string, mixed>  $query */
    private function page(array $query = []): TestResponse
    {
        return $this->get(route('participants.index', ['training' => $this->run, ...$query]))->assertOk();
    }

    /** @return list<string> */
    private function names(array $query): array
    {
        return array_column($this->page($query)->inertiaProps('participants.data'), 'name');
    }

    public function test_a_proof_waiting_to_be_checked_is_told_apart_from_pending(): void
    {
        $this->register($this->run, ['lname' => 'SENT', 'status' => 'Pending', 'proof_file' => 'a/b.jpg']);
        $this->register($this->run, ['lname' => 'OWES', 'status' => 'Pending']);
        $this->register($this->run, ['lname' => 'DONE', 'status_training' => 'Completed']);
        $this->actingAs($this->hrdAdmin());

        $this->page()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts', ['All' => 3, 'Pending' => 1, 'For Verification' => 1, 'Paid' => 1, 'Promissory Note' => 0, 'Not Qualified' => 0, 'Cancelled' => 0, 'Completed' => 1])
            ->where('summary.holding', 3)->where('summary.certificates', 1));
        $this->assertSame(['SENT, JUAN'], $this->names(['status' => 'For Verification']));
        $this->assertSame(['OWES, JUAN'], $this->names(['status' => 'Pending']));
        $this->assertSame(['DONE, JUAN'], $this->names(['status' => 'Completed']));

        // "Everyone in this list" and the export mean the list on screen.
        $this->post(route('participants.training-status', $this->run), ['all' => true, 'status' => 'For Verification', 'status_training' => 'Completed'])->assertSessionHasNoErrors();
        $this->assertSame(2, Participant::query()->where('status_training', 'Completed')->count());
        $this->assertStringNotContainsString('OWES', $this->get(route('participants.export', [$this->run, 'status' => 'For Verification']))->streamedContent());
    }

    public function test_the_list_sorts_only_by_known_columns(): void
    {
        $this->register($this->run, ['lname' => 'A', 'agency_name' => 'Zed']);
        $this->register($this->run, ['lname' => 'B', 'agency_name' => 'Alpha']);
        $this->actingAs($this->hrdAdmin());

        $this->assertSame(['B, JUAN', 'A, JUAN'], $this->names(['sort' => 'agency']));
        $this->assertSame(['B, JUAN', 'A, JUAN'], $this->names(['sort' => 'name', 'direction' => 'desc']));
        $this->assertSame(['A, JUAN', 'B, JUAN'], $this->names(['sort' => 'ip_address desc--']));
    }

    public function test_attendance_is_marked_by_hand_for_today_and_days_past(): void
    {
        $p = $this->register($this->run);
        $this->register($this->run, ['lname' => 'GONE', 'status' => 'Cancelled']);
        $mark = fn (int $day, ?string $status) => $this->post(route('participants.attendance', [$this->run, $p]), compact('day', 'status'));
        $this->actingAs($this->fieldOffice('DOH'));

        $this->page(['tab' => 'attendance'])->assertInertia(fn (AssertableInertia $page) => $page
            ->has('participants.data', 1)->has('days', 3)->where('days.1.state', 0)
            ->where('summary.checkedIn', 0)->where('summary.unchecked', 1));

        $mark(1, 'Absent')->assertSessionHasNoErrors();
        $mark(2, 'Late')->assertSessionHasNoErrors();
        $this->travel(20)->minutes();
        // Pressed again: the time of arrival stays.
        $mark(2, 'Late');
        $mark(3, 'Present')->assertSessionHasErrors('day');
        $mark(2, 'Sleeping')->assertSessionHasErrors('status');
        $this->assertSame(['Absent', 'Late 08:05 AM', ''], [$p->refresh()->day1_status, $p->day2_status, $p->day3_status]);
        $this->assertSame(2, DB::table('audit_log')->where('action', 'ATTENDANCE_RECORDED')->count());

        $this->page(['tab' => 'attendance'])->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.checkedIn', 1)->where('participants.data.0.attendance.1', ['status' => 'Late', 'time' => '08:05 AM']));
        $this->assertSame([], $this->names(['tab' => 'attendance', 'unchecked' => 1]));

        $mark(1, null)->assertSessionHasNoErrors();
        $this->assertSame('', $p->refresh()->day1_status);
    }

    public function test_the_camera_is_noted_per_day_for_online_and_hybrid_only(): void
    {
        $p = $this->register($this->run);
        $this->actingAs($this->hrdAdmin());
        $set = fn (int $day, bool $on) => $this->post(route('participants.camera', $this->run), ['ids' => [$p->id], 'day' => $day, 'on' => $on]);
        $days = fn (): array => $this->page(['tab' => 'attendance'])->inertiaProps('participants.data')[0]['cameraDays'];

        // Face to face.
        $this->page(['tab' => 'attendance'])->assertInertia(fn (AssertableInertia $page) => $page->where('checksCamera', false));
        $set(1, true)->assertNotFound();

        foreach (['Online', 'Hybrid'] as $mode) {
            $this->run->forceFill(['mode' => $mode])->save();
            $this->page(['tab' => 'attendance'])->assertInertia(fn (AssertableInertia $page) => $page->where('checksCamera', true));
            $set(1, true)->assertSessionHasNoErrors();
            $set(1, true)->assertSessionHasNoErrors();
            $set(2, true)->assertSessionHasNoErrors();
            $this->assertSame([1, 2], $days());
            $set(2, false)->assertSessionHasNoErrors();
            $this->assertSame([1], $days());
            $set(1, false)->assertSessionHasNoErrors();
        }

        // Only real changes are logged, and tomorrow has not come.
        $this->assertSame(8, DB::table('audit_log')->where('action', 'CAMERA_RECORDED')->count());
        $set(3, true)->assertSessionHasErrors('day');

        $p->forceFill(['status' => 'Cancelled'])->save();
        $set(1, true)->assertSessionHasErrors('day');

        // The page still opens where the table has not been added yet.
        Schema::drop('camera_checks');
        $this->page(['tab' => 'attendance'])->assertInertia(fn (AssertableInertia $page) => $page->where('checksCamera', false));
    }

    public function test_attendance_and_group_payment_stay_inside_the_office_and_the_training(): void
    {
        $other = $this->register($this->run, ['location' => 'MANILA', 'status' => 'Pending']);
        $elsewhere = $this->register($this->training(['name' => 'Another']), ['status' => 'Pending']);
        $this->actingAs($this->fieldOffice('DOH'));

        foreach ([$other, $elsewhere] as $p) {
            $this->post(route('participants.attendance', [$this->run, $p]), ['day' => 1, 'status' => 'Present'])->assertNotFound();
        }

        // One person out of reach stops the whole group.
        $this->run->forceFill(['mode' => 'Online'])->save();
        $mine = $this->register($this->run);
        foreach ([$other, $elsewhere] as $p) {
            $this->post(route('participants.camera', $this->run), ['ids' => [$mine->id, $p->id], 'day' => 1, 'on' => true])->assertNotFound();
        }
        $this->assertSame(0, DB::table('camera_checks')->count());
        $second = $this->register($this->run);
        $this->post(route('participants.camera', $this->run), ['ids' => [$mine->id, $second->id], 'day' => 1, 'on' => true])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('camera_checks')->count());

        $this->post(route('participants.group-payment', $this->run), ['ids' => [$other->id, $elsewhere->id], 'status' => 'Paid', 'orno' => '1', 'ordate' => '2026-03-03'])
            ->assertSessionHasErrors('ids');
        $this->assertSame(2, Participant::query()->where('status', 'Pending')->count());
        // The office tab compares offices, so it is HRD's.
        $this->page(['tab' => 'offices'])->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'participants')->where('offices', []));
    }

    public function test_being_marked_absent_is_not_attending_a_supervisory_course(): void
    {
        DB::table('supervisory_courses')->insert(['name' => $this->run->name]);
        $this->register($this->run, ['day1_status' => 'Absent', 'day2_status' => 'Excused']);
        $came = $this->register($this->run, ['day1_status' => 'Late']);

        $this->assertSame([$came->id], app(SupervisoryService::class)->attended()->pluck('id')->all());
    }

    public function test_one_receipt_covers_a_group_and_leaves_other_receipts_alone(): void
    {
        Mail::fake();
        $owes = $this->register($this->run, ['status' => 'Pending']);
        $note = $this->register($this->run, ['status' => 'Promissory Note']);
        $paid = $this->register($this->run, ['orno' => '111']);
        $gone = $this->register($this->run, ['status' => 'Cancelled']);
        $ids = [$owes->id, $note->id, $paid->id, $gone->id];
        $this->actingAs($this->hrdAdmin());

        $this->post(route('participants.group-payment', $this->run), ['ids' => $ids, 'status' => 'Paid'])->assertSessionHasErrors(['orno', 'ordate']);

        $this->post(route('participants.group-payment', $this->run), ['ids' => $ids, 'status' => 'Paid', 'orno' => '0999', 'ordate' => '2026-03-03', 'collecting_officer' => 'CASHIER'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['0999', '0999', '111', ''], array_map(fn ($p) => $p->refresh()->orno, [$owes, $note, $paid, $gone]));
        $this->assertSame('Cancelled', $gone->status);
        $this->assertSame(2, DB::table('audit_log')->where('action', 'PAYMENT_STATUS_CHANGED')->count());
        Mail::assertSent(ParticipantUpdate::class, 2);

        $this->post(route('undo'), ['token' => array_key_last(session('undo_decisions'))])->assertSessionHasNoErrors();
        $this->assertSame(['Pending', 'Promissory Note'], [$owes->refresh()->status, $note->refresh()->status]);
    }

    public function test_payment_history_and_food_restrictions_load_only_when_opened(): void
    {
        $p = $this->register($this->run, ['status' => 'Pending', 'food_restrictions' => 'No shellfish']);
        $this->register($this->run, ['food_restrictions' => 'N/A']);
        $theirs = $this->register($this->run, ['location' => 'MANILA', 'food_restrictions' => 'Vegan']);
        $this->actingAs($this->fieldOffice('DOH'));
        $this->post(route('participants.payment', $p), ['status' => 'Paid', 'orno' => '55', 'ordate' => '2026-03-03']);
        $this->post(route('participants.payment', $p), ['status' => 'Pending']);

        $this->page(['history' => $p->id])->assertDontSee('No shellfish')->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('history')->missing('restrictions')->missing('sheet')->where('summary.food', 1)
            ->reloadOnly('restrictions', fn (AssertableInertia $r) => $r->has('restrictions', 1)->where('restrictions.0.food', 'No shellfish'))
            ->reloadOnly('sheet', fn (AssertableInertia $r) => $r->has('sheet', 2))
            ->reloadOnly('history', fn (AssertableInertia $r) => $r->has('history', 2)
                ->where('history.0.what', 'Marked Paid')->where('history.0.detail', 'OR 55. Dated 2026-03-03')
                ->where('history.1.what', 'Marked Pending')->where('history.1.detail', 'Was OR 55')));

        $this->get(route('participants.index', ['training' => $this->run, 'history' => $theirs->id]), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => $this->page()->inertiaPage()['version'] ?? '',
            'X-Inertia-Partial-Component' => 'participants/Index', 'X-Inertia-Partial-Data' => 'history',
        ])->assertNotFound();
    }

    public function test_offices_and_revenue_add_up(): void
    {
        $this->register($this->run, ['location' => 'HRep', 'prime_hrm_discount' => 'Yes', 'orno' => '7']);
        $this->register($this->run, ['location' => 'HREP', 'status' => 'Pending', 'proof_file' => 'x']);
        $this->register($this->run, ['location' => 'DOH', 'status' => 'Promissory Note']);
        $this->register($this->run, ['location' => 'DOH', 'status' => 'Cancelled']);
        $this->actingAs($this->hrdAdmin());

        $this->page(['tab' => 'offices'])->assertInertia(fn (AssertableInertia $page) => $page->has('offices', 2)
            ->where('offices.0', fn ($o) => $o['code'] === 'HREP' && $o['holding'] === 2 && $o['paid'] === 1 && $o['checking'] === 1)
            ->where('offices.1', fn ($o) => $o['code'] === 'DOH' && $o['holding'] === 1 && $o['promissory'] === 1 && $o['closed'] === 1));

        // A 1,000 fee, less 20%.
        $revenue = $this->page()->inertiaProps('revenue');
        $this->assertEquals([1000, 200, 800, 1000], [$revenue['assessed'], $revenue['discount'], $revenue['collected'], $revenue['promissory']]);

        $this->run->forceFill(['fee' => '0'])->save();
        $this->page()->assertInertia(fn (AssertableInertia $page) => $page->where('revenue', null));
    }

    public function test_a_supervisory_document_is_verified_once_by_the_right_office(): void
    {
        DB::table('supervisory_courses')->insert(['name' => $this->run->name]);
        $p = $this->register($this->run);
        DB::table('supervisory_documents')->insert(['participant_id' => $p->id, 'file_path' => 'x.pdf']);

        $this->actingAs($this->fieldOffice('MANILA'))->post(route('participants.verify-document', $p))->assertForbidden();
        $this->actingAs($this->fieldOffice('DOH'));
        $this->page()->assertInertia(fn (AssertableInertia $page) => $page->where('summary.toVerify', 1)->where('participants.data.0.document.verified', false));
        $this->post(route('participants.verify-document', $p))->assertSessionHasNoErrors();
        $this->post(route('participants.verify-document', $p));
        $this->page()->assertInertia(fn (AssertableInertia $page) => $page->where('summary.toVerify', 0)->where('participants.data.0.document.verified', true));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'SUPERVISORY_DOCUMENT_VERIFIED')->count());
    }
}
