<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** Online participants scan the code HRD shows, log in, and check in. */
class OnlineCheckInTest extends TestCase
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
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();
        // Day 2 of 3, at the start of a code.
        $this->travelTo(now('Asia/Manila')->setDate(2026, 3, 3)->setTime(14, 0));
        $this->run = $this->training(['mode' => 'Online']);
    }

    private function code(): string
    {
        $url = $this->actingAs($this->hrdAdmin(['username' => 'hrd' . random_int(1, 999999)]))
            ->get(route('participants.check-in-code', $this->run))->assertOk()->inertiaProps('url');
        auth()->logout();

        return $url;
    }

    private function logIn(Participant $participant): static
    {
        ParticipantProfile::query()->firstWhere('email', $participant->email)
            ?? ParticipantProfile::forceCreate(['email' => $participant->email, 'password' => Hash::make('a-long-password-1'), 'data' => ['fname' => 'JUAN']]);

        return $this->withSession(['participant_email' => $participant->email, 'participant_key' => ParticipantProfile::sessionKey($participant->email)]);
    }

    public function test_the_code_leads_through_the_login_to_the_check_in(): void
    {
        $p = $this->register($this->run);
        ParticipantProfile::forceCreate(['email' => $p->email, 'password' => Hash::make('a-long-password-1'), 'data' => ['fname' => 'JUAN']]);
        $page = route('my-trainings.check-in');

        $this->get($this->code())->assertRedirect($page);
        $this->get($page)->assertRedirect(route('my-trainings.index'));
        // The code on screen has changed twice by the time they are in.
        $this->travel(11)->minutes();
        $this->post(route('my-trainings.log-in'), ['email' => $p->email, 'password' => 'a-long-password-1'])->assertRedirect($page);
        $this->get($page)->assertInertia(fn (AssertableInertia $i) => $i->where('day', 2)->where('people.0.allowed', true)->where('people.0.here', false));

        $this->post(route('my-trainings.check-in.store', $p))->assertRedirect($page);
        $this->travel(5)->minutes();
        // Again: the first time stays.
        $this->post(route('my-trainings.check-in.store', $p))->assertSessionHasNoErrors();
        $this->assertSame(['', 'Present 02:11 PM', ''], [$p->refresh()->day1_status, $p->day2_status, $p->day3_status]);
        $this->get($page)->assertInertia(fn (AssertableInertia $i) => $i->where('people.0.here', true)->where('people.0.time', '02:11 PM'));
        $this->assertSame(['participant'], DB::table('audit_log')->where('action', 'ATTENDANCE_RECORDED')->pluck('actor')->all());
    }

    public function test_checking_in_is_limited_for_each_account(): void
    {
        [$one, $two] = [$this->register($this->run, ['email' => 'one@example.ph']), $this->register($this->run, ['email' => 'two@example.ph'])];
        $url = $this->code();

        RateLimiter::increment('check-in:one@example.ph', 300, 30);
        foreach ([$one, $two] as $p) {
            $this->logIn($p)->get($url);
            $this->post(route('my-trainings.check-in.store', $p))->assertRedirect(route('my-trainings.check-in'));
        }

        $this->assertSame('', $one->refresh()->day2_status);
        $this->assertStringStartsWith('Present', $two->refresh()->day2_status);
    }

    public function test_an_old_or_made_up_code_is_refused(): void
    {
        $p = $this->register($this->run);
        $url = $this->code();
        $this->logIn($p);

        // Without a scan there is nothing to check in to.
        $this->post(route('my-trainings.check-in.store', $p));
        $this->get(substr($url, 0, -4) . '0000')->assertInertia(fn (AssertableInertia $i) => $i->component('public/CheckInExpired'));
        $this->travel(10)->minutes();
        $this->get($url)->assertInertia(fn (AssertableInertia $i) => $i->component('public/CheckInExpired'));
        $this->post(route('my-trainings.check-in.store', $p));
        $this->assertSame('', $p->refresh()->day2_status);

        // A good scan runs out too.
        $this->get($this->code())->assertRedirect(route('my-trainings.check-in'));
        $this->travel(31)->minutes();
        $this->post(route('my-trainings.check-in.store', $p))->assertRedirect(route('my-trainings.index'));
        $this->assertSame('', $p->refresh()->day2_status);
    }

    public function test_only_confirmed_people_on_the_training_check_in(): void
    {
        $pending = $this->register($this->run, ['status' => 'Pending']);
        $note = $this->register($this->run, ['status' => 'Promissory Note']);
        $other = $this->register($this->training(['name' => 'Another Course']));
        $url = $this->code();
        $send = fn (Participant $p) => $this->post(route('my-trainings.check-in.store', $p));

        $this->logIn($pending)->get($url);
        $this->get(route('my-trainings.check-in'))->assertInertia(fn (AssertableInertia $i) => $i->where('people.0.allowed', false));
        $send($pending)->assertSessionHasErrors('present');
        $send($note)->assertNotFound();

        $this->logIn($other)->get(route('my-trainings.check-in'))->assertInertia(fn (AssertableInertia $i) => $i->has('people', 0));
        $send($other)->assertNotFound();

        $this->logIn($note);
        $send($note)->assertSessionHasNoErrors();
        $this->assertSame(['', 'Present 02:00 PM'], [$pending->refresh()->day2_status, $note->refresh()->day2_status]);

        // Nothing to pay, so nothing to wait for.
        $this->run->forceFill(['fee' => '0'])->save();
        $this->logIn($pending);
        $send($pending)->assertSessionHasNoErrors();
        $this->assertSame('Present 02:00 PM', $pending->refresh()->day2_status);
    }

    public function test_the_code_is_for_hrd_on_a_day_of_an_online_or_hybrid_training(): void
    {
        $code = fn () => $this->get(route('participants.check-in-code', $this->run));

        $this->actingAs($this->fieldOffice('DOH'));
        $code()->assertForbidden();
        $this->actingAs($this->hrdAdmin());
        $this->get(route('participants.index', $this->run))->assertInertia(fn (AssertableInertia $i) => $i->where('canCheckIn', true));
        $this->run->forceFill(['mode' => 'Hybrid'])->save();
        $code()->assertInertia(fn (AssertableInertia $i) => $i->where('day', 2)->where('qr', fn (string $svg) => str_contains($svg, '<svg')));

        $this->travelTo(now('Asia/Manila')->setDate(2026, 3, 5)->setTime(9, 0));
        // Two days idle signs staff out, so start again.
        $this->flushSession()->actingAs($this->hrdAdmin(['username' => 'hrd2']));
        $code()->assertInertia(fn (AssertableInertia $i) => $i->where('day', null)->where('url', null));
        $this->run->forceFill(['mode' => 'Face to Face'])->save();
        $code()->assertNotFound();
        $this->get(route('participants.index', $this->run))->assertInertia(fn (AssertableInertia $i) => $i->where('canCheckIn', false));
    }
}
