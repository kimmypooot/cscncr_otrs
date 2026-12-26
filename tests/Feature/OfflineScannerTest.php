<?php

namespace Tests\Feature;

use App\Models\AttendanceScanner;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\StaffUser;
use App\Models\Training;
use App\Services\AttendanceService;
use App\Services\MaintenanceMode;
use App\Services\ScannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** Phones at the venue: no login, often no internet, and never more than the account that made the link may do. */
class OfflineScannerTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    private Training $training;

    private StaffUser $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();

        // 8:05 AM in Manila, on the second of three days.
        $this->travelTo('2026-03-03 00:05:00');
        $this->training = $this->training();
        $this->hrd = $this->hrdAdmin();
    }

    protected function tearDown(): void
    {
        MaintenanceMode::flush();

        parent::tearDown();
    }

    /** @return array{AttendanceScanner, array<string,string>} The link and the header an unlocked phone sends. */
    private function phone(?StaffUser $by = null, bool $practice = false): array
    {
        [$scanner, $code] = app(ScannerService::class)->issue($this->training, $by ?? $this->hrd, 'Door A', $practice);
        $grant = $this->postJson(route('scan.unlock', $scanner->token), ['code' => $code])->assertOk()->json('grant');

        return [$scanner, ['X-Scan-Grant' => $grant]];
    }

    /** @param  array<string,string>  $header */
    private function send(AttendanceScanner $scanner, array $header, Participant $participant, string $at): TestResponse
    {
        return $this->postJson(route('scan.sync', $scanner->token), ['scans' => [['id' => 'a', 'participant' => $participant->id, 'at' => $at]]], $header);
    }

    public function test_staff_set_up_a_link_and_see_its_code_once(): void
    {
        $page = route('scanners.index', $this->training);
        $this->get($page)->assertRedirect('/login');

        $this->actingAs($this->hrd)->post($page, ['label' => 'Door A', 'practice' => false])->assertSessionHasNoErrors();
        $scanner = AttendanceScanner::query()->sole();
        $this->assertSame('2026-03-11 23:59', $scanner->expires_at->setTimezone('Asia/Manila')->format('Y-m-d H:i'));
        $this->get($page)->assertInertia(fn ($p) => $p->has('scanners', 1)->where('scanners.0.state', 'active')->missing('scanners.0.token')->missing('scanners.0.code_hash'));
        $this->assertDatabaseHas('audit_log', ['action' => 'SCANNER_CREATED', 'entity_id' => (string) $this->training->id]);

        $this->training->forceFill(['mode' => 'Online'])->save();
        $this->get($page)->assertNotFound();
        $this->post($page, ['practice' => false])->assertSessionHasErrors('label');

        $this->training->forceFill(['mode' => 'Hybrid', 'start_date' => '2026-01-05', 'end_date' => '2026-01-06'])->save();
        $this->post($page, ['practice' => false])->assertSessionHasErrors('label');
    }

    public function test_the_list_needs_the_code_and_holds_no_working_qr_code(): void
    {
        $p = $this->register($this->training, ['email' => 'Maria@example.ph ', 'status' => Participant::STATUS_PENDING, 'day1_status' => 'Present 07:55 AM']);
        $this->register($this->training, ['status' => Participant::STATUS_CANCELLED]);
        $profile = ParticipantProfile::forceCreate(['email' => 'maria@example.ph', 'data' => []]);
        [$scanner, $header] = $this->phone();
        $roster = route('scan.roster', $scanner->token);

        $this->get(route('scan.show', $scanner->token))->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()')
            ->assertDontSee('SANTOS');
        $this->get('/login')->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $this->postJson(route('scan.unlock', $scanner->token), ['code' => 'wrong'])->assertUnprocessable();
        $this->getJson($roster)->assertUnauthorized();
        $this->getJson($roster, ['X-Scan-Grant' => 'made up'])->assertUnauthorized();
        [, $other] = $this->phone();
        $this->getJson($roster, $other)->assertUnauthorized();

        $attendance = app(AttendanceService::class);
        $response = $this->getJson($roster, $header)->assertOk()->assertJsonCount(1, 'people')
            ->assertJsonPath('people.0.status', 'Pending')
            ->assertJsonPath('people.0.days', ['07:55 AM', null, null])
            ->assertJsonPath('people.0.codes', [hash('sha256', $attendance->code($p)), hash('sha256', $attendance->code($profile))])
            ->assertJsonPath('days.1.date', '2026-03-03');
        $this->assertStringNotContainsString($attendance->code($profile), (string) $response->getContent());
        $this->assertStringNotContainsStringIgnoringCase('maria@example.ph', (string) $response->getContent());
    }

    public function test_a_scan_sent_later_keeps_its_own_day_and_time(): void
    {
        $p = $this->register($this->training);
        [$scanner, $header] = $this->phone();

        // Scanned on day 2 at 8:05 AM, sent the day after.
        $this->travelTo('2026-03-04 02:00:00');
        $this->send($scanner, $header, $p, '2026-03-03T00:05:00.000Z')->assertOk()->assertJsonPath('results.0.status', 'recorded');
        $this->assertSame(['', 'Present 08:05 AM', ''], [$p->refresh()->day1_status, $p->day2_status, $p->day3_status]);

        // Another phone had them too: the arrival already saved stays.
        [$second, $its] = $this->phone();
        $this->send($second, $its, $p, '2026-03-03T00:20:00.000Z')->assertJsonPath('results.0.status', 'already');
        $this->assertSame('Present 08:05 AM', $p->refresh()->day2_status);

        // A phone whose clock runs ahead is given the time of sending.
        $this->send($scanner, $header, $p, '2026-03-09T00:00:00.000Z')->assertJsonPath('results.0.status', 'recorded');
        $this->assertSame('Present 10:00 AM', $p->refresh()->day3_status);

        $row = DB::table('audit_log')->where('action', 'ATTENDANCE_RECORDED')->first();
        $this->assertSame($this->hrd->username, $row->actor);
        $this->assertStringContainsString('Door A', $row->detail);
        $this->assertSame(2, DB::table('audit_log')->where('action', 'ATTENDANCE_RECORDED')->count());
    }

    public function test_one_refused_scan_does_not_hold_back_the_rest(): void
    {
        $mine = $this->register($this->training, ['location' => 'DOH']);
        $elsewhere = $this->register($this->training, ['location' => 'MANILA']);
        $another = $this->register($this->training(['name' => 'Another Course']), ['location' => 'DOH']);
        $cancelled = $this->register($this->training, ['location' => 'DOH', 'status' => Participant::STATUS_CANCELLED]);
        [$scanner, $header] = $this->phone($this->fieldOffice('DOH'));

        $this->getJson(route('scan.roster', $scanner->token), $header)->assertJsonCount(1, 'people');
        $scans = array_map(fn (Participant $p): array => ['id' => "s{$p->id}", 'participant' => $p->id, 'at' => '2026-03-03T00:05:00Z'], [$elsewhere, $another, $cancelled, $mine]);
        $scans[] = ['id' => 'off-day', 'participant' => $mine->id, 'at' => '2026-02-27T00:05:00Z'];

        $results = $this->postJson(route('scan.sync', $scanner->token), ['scans' => $scans], $header)->assertOk()->json('results');
        $this->assertSame(['refused', 'refused', 'refused', 'recorded', 'refused'], array_column($results, 'status'));
        $this->assertSame('Present 08:05 AM', $mine->refresh()->day2_status);
        foreach ([$elsewhere, $another, $cancelled] as $other) {
            $this->assertSame('', $other->refresh()->day2_status);
        }
    }

    public function test_a_practice_link_saves_nothing(): void
    {
        $p = $this->register($this->training);
        [$scanner, $header] = $this->phone(practice: true);

        $this->send($scanner, $header, $p, '2026-03-03T00:05:00Z')->assertJsonPath('results.0.status', 'recorded');
        $this->assertSame('', $p->refresh()->day2_status);
        $this->assertSame(0, DB::table('audit_log')->where('action', 'ATTENDANCE_RECORDED')->count());
    }

    public function test_a_link_stops_when_turned_off_expired_or_without_its_account(): void
    {
        $doh = $this->fieldOffice('DOH');
        [$scanner, $header] = $this->phone($doh);
        $roster = route('scan.roster', $scanner->token);

        $this->actingAs($this->fieldOffice('MANILA'));
        $this->get(route('scanners.index', $this->training))->assertInertia(fn ($p) => $p->has('scanners', 0));
        $this->delete(route('scanners.destroy', $scanner))->assertForbidden();
        $this->getJson($roster, $header)->assertOk();

        $this->actingAs($this->hrd)->delete(route('scanners.destroy', $scanner))->assertRedirect();
        $this->getJson($roster, $header)->assertStatus(410);
        $this->postJson(route('scan.sync', $scanner->token), ['scans' => []], $header)->assertStatus(410);
        $this->get(route('scan.show', $scanner->token))->assertInertia(fn ($p) => $p->where('state', 'off'));
        $this->get(route('scan.show', str_repeat('x', 40)))->assertInertia(fn ($p) => $p->where('state', 'unknown'));

        [$second, $its] = $this->phone($doh);
        DB::table('users_cscncr')->where('id', $doh->id)->delete();
        $this->getJson(route('scan.roster', $second->token), $its)->assertStatus(410);

        [$third, $header] = $this->phone();
        $this->travelTo('2026-03-11 16:00:00');
        $this->getJson(route('scan.roster', $third->token), $header)->assertStatus(410);
        $this->get(route('scan.show', $third->token))->assertInertia(fn ($p) => $p->where('state', 'expired'));
    }

    public function test_the_phone_keeps_working_while_the_public_site_is_closed(): void
    {
        [$scanner, $header] = $this->phone();
        DB::table('system_settings')->insert(['setting_key' => 'maintenance_mode', 'setting_value' => '1']);
        MaintenanceMode::flush();
        $this->get(route('trainings.index'))->assertServiceUnavailable();

        $this->get(route('scan.show', $scanner->token))->assertInertia(fn ($p) => $p->component('scan/Station', false));
        $this->getJson(route('scan.roster', $scanner->token), $header)->assertOk();
    }

    public function test_marks_made_by_hand_are_respected(): void
    {
        $late = $this->register($this->training, ['lname' => 'ABAD', 'day2_status' => 'Late']);
        $absent = $this->register($this->training, ['lname' => 'BELLO', 'day2_status' => 'Absent']);
        [$scanner, $header] = $this->phone();

        $this->getJson(route('scan.roster', $scanner->token), $header)
            ->assertJsonPath('people.0.days.1', 'time not recorded')
            ->assertJsonPath('people.1.days.1', null);

        $this->send($scanner, $header, $late, '2026-03-03T00:05:00Z')->assertJsonPath('results.0.status', 'already');
        $this->send($scanner, $header, $absent, '2026-03-03T00:05:00Z')->assertJsonPath('results.0.status', 'recorded');
        $this->assertSame(['Late', 'Present 08:05 AM'], [$late->refresh()->day2_status, $absent->refresh()->day2_status]);
    }

    public function test_the_sidebar_links_list_the_right_trainings(): void
    {
        $online = $this->training(['name' => 'Online Course', 'mode' => 'Online']);
        $this->training(['name' => 'Old Course', 'start_date' => '2025-01-06', 'end_date' => '2025-01-07']);
        $this->training(['name' => 'Ended Last Month', 'start_date' => '2026-02-03', 'end_date' => '2026-02-04']);
        DB::table('output_trainings')->insert(['training_id' => $online->id, 'created_by' => 'x', 'created_at' => now()]);

        $this->actingAs($this->hrd);
        $this->get(route('choose.attendance'))->assertInertia(fn ($p) => $p->has('trainings', 1)->where('trainings.0.id', $this->training->id)->where('trainings.0.today', true));
        $this->get(route('choose.outputs'))->assertInertia(fn ($p) => $p->has('trainings', 3));
        $this->get(route('choose.certificates'))->assertInertia(fn ($p) => $p->has('trainings', 3));

        $this->actingAs($this->fieldOffice('DOH'));
        $this->get(route('choose.attendance'))->assertInertia(fn ($p) => $p->has('trainings', 1));
        $this->get(route('choose.outputs'))->assertInertia(fn ($p) => $p->has('trainings', 1)->where('trainings.0.id', $online->id));
        $this->get(route('choose.certificates'))->assertForbidden();
    }
}
