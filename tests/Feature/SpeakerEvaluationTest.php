<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Speaker;
use App\Models\SpeakerRating;
use App\Models\Training;
use App\Services\EvaluationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** Who is asked about which speaker, on which day, and what HRD reads. */
class SpeakerEvaluationTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    private Training $training;

    private Speaker $ana;

    private Speaker $ben;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();

        // The second of three days, March 2 to 4.
        $this->travelTo('2026-03-03 08:00:00');
        $this->training = $this->training();
        [$this->ana, $this->ben] = array_map(fn (string $name): Speaker => Speaker::forceCreate(['name' => $name, 'created_by' => 'x']), ['Ana Reyes', 'Ben Cruz']);
        // Ana on the first two days, Ben on the first and the last.
        $this->assign([[$this->ana, [1, 2]], [$this->ben, [3, 1]]]);
    }

    /** @param  list<array{Speaker, list<int>}>  $rows */
    private function assign(array $rows): void
    {
        $this->actingAs($this->hrdAdmin(['username' => 'hrd' . random_int(1, 999999)]))
            ->put(route('evaluations.assign', $this->training), ['speakers' => array_map(fn (array $row): array => ['speaker_id' => $row[0]->id, 'topic' => null, 'days' => $row[1]], $rows)])
            ->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function logIn(Participant $participant): static
    {
        $email = mb_strtolower(trim($participant->email));
        ParticipantProfile::query()->firstWhere('email', $email)
            ?? ParticipantProfile::forceCreate(['email' => $email, 'password' => Hash::make('a-long-password-1'), 'data' => ['fname' => 'JUAN']]);

        return $this->withSession(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)]);
    }

    /** @return array<string, int|string> */
    private function rating(int $value, string $comments = ''): array
    {
        return array_fill_keys(array_keys(EvaluationService::STATEMENTS), $value) + ['comments' => $comments];
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private function answers(array $over = []): array
    {
        $answers = array_fill_keys(array_keys(EvaluationService::QUESTIONS), 'Fine');

        foreach (EvaluationService::SECTIONS as $key => $section) {
            $answers += array_fill_keys(array_keys($section['statements']), 4);
            $answers += $section['comments'] ? ["{$key}_comments" => 'None'] : [];
        }

        return $over + $answers;
    }

    public function test_a_speaker_is_rated_once_at_the_end_of_days_in_a_row(): void
    {
        $due = app(EvaluationService::class)->due($this->training);

        $this->assertSame([1, 2, 3], array_keys($due));
        $this->assertSame(['Ben Cruz'], array_column($due[1], 'name'));
        $this->assertSame([[1, 2]], array_column($due[2], 'days'));

        // The training became one day long: Ana is rated on that day.
        $this->training->forceFill(['end_date' => '2026-03-02'])->save();
        $this->assertSame(['Ana Reyes', 'Ben Cruz'], array_column(app(EvaluationService::class)->due($this->training->refresh())[1], 'name'));
    }

    public function test_the_code_on_the_wall_leads_to_ones_own_form_after_logging_in(): void
    {
        $code = route('evaluate', [$this->training, 2]);
        $p = $this->register($this->training, ['status' => Participant::STATUS_PENDING]);
        $this->register($this->training);

        $this->get($code)->assertRedirect(route('my-trainings.index'));
        $this->logIn($p);
        $this->post(route('my-trainings.log-in'), ['email' => $p->email, 'password' => 'a-long-password-1'])->assertRedirect($code);
        $this->get($code)->assertRedirect(route('my-trainings.evaluation', [$p, 2]));
        $this->get(route('my-trainings.evaluation', [$p, 2]))->assertOk()
            ->assertInertia(fn ($page) => $page->has('form.speakers', 1)->where('form.speakers.0.name', 'Ana Reyes'));

        // Tomorrow's code does not open today.
        $this->get(route('evaluate', [$this->training, 3]))->assertInertia(fn ($page) => $page->has('people', 0)->where('reason', 'other-day'));
        $this->get(route('my-trainings.evaluation', [$p, 3]))->assertNotFound();
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->has('registrations.0.evaluations', 3)->where('registrations.0.evaluations.2.open', false));
    }

    public function test_only_people_on_the_training_can_answer(): void
    {
        $elsewhere = $this->register($this->training(['name' => 'Another Course']));
        $cancelled = $this->register($this->training, ['status' => Participant::STATUS_CANCELLED]);
        $mine = $this->register($this->training);

        foreach ([$elsewhere, $cancelled] as $p) {
            $this->logIn($p)->get(route('evaluate', [$this->training, 2]))->assertInertia(fn ($page) => $page->where('reason', 'not-registered'));
        }
        $this->get(route('my-trainings.evaluation', [$cancelled, 2]))->assertNotFound();
        $this->get(route('my-trainings.evaluation', [$mine, 2]))->assertNotFound();
        $this->post(route('my-trainings.evaluation.store', [$mine, 2]), ['ratings' => [$this->ana->id => $this->rating(1)]])->assertNotFound();
        $this->assertSame(0, Evaluation::query()->count());
    }

    public function test_people_sharing_an_email_address_choose_who_is_answering(): void
    {
        $first = $this->register($this->training, ['fname' => 'ANNA', 'email' => 'shared@example.ph']);
        $second = $this->register($this->training, ['fname' => 'BERT', 'email' => 'shared@example.ph']);

        $this->logIn($first)->get(route('evaluate', [$this->training, 2]))->assertInertia(fn ($page) => $page->has('people', 2)->where('people.1.id', $second->id));
    }

    public function test_absent_people_are_not_asked_about_speakers_they_did_not_see(): void
    {
        $missedBoth = $this->register($this->training, ['day1_status' => 'Absent', 'day2_status' => 'Excused']);
        $sawOne = $this->register($this->training, ['day1_status' => 'Present 08:00 AM', 'day2_status' => 'Absent']);
        $days = fn (Participant $p): array => array_column(app(EvaluationService::class)->days($p, $this->training), 'day');

        $this->assertSame([3], $days($missedBoth));
        $this->assertSame([1, 2, 3], $days($sawOne));
    }

    public function test_every_statement_is_needed_and_sending_again_replaces(): void
    {
        $p = $this->register($this->training);
        $url = route('my-trainings.evaluation.store', [$p, 2]);
        $this->logIn($p);

        $this->post($url, $this->answers(['ratings' => [$this->ana->id => ['pace' => 6] + $this->rating(4)]]))->assertSessionHasErrors("ratings.{$this->ana->id}.pace");
        $this->post($url, [])->assertSessionHasErrors(["ratings.{$this->ana->id}.knowledge", 'design_needs', 'administration_comments', 'learned']);
        $this->assertSame(0, Evaluation::query()->count());

        // Ben does not finish that day, so a rating for him is not taken.
        $this->post($url, $this->answers(['learned' => 'A lot', 'ratings' => [$this->ana->id => $this->rating(3, 'Ok'), $this->ben->id => $this->rating(1, 'Ok')]]))->assertRedirect(route('my-trainings.index'));
        $this->post($url, $this->answers(['learned' => 'Even more', 'ratings' => [$this->ana->id => $this->rating(5, 'Clear')]]))->assertSessionHasNoErrors();

        $this->assertSame('Even more', Evaluation::query()->sole()->learned);
        $this->assertSame([$this->ana->id, 5, 'Clear'], array_values(SpeakerRating::query()->sole()->only('speaker_id', 'knowledge', 'comments')));
        $this->get(route('my-trainings.evaluation', [$p, 2]))->assertInertia(fn ($page) => $page->where("saved.ratings.{$this->ana->id}.pace", 5));
    }

    public function test_a_low_rating_on_application_asks_why(): void
    {
        $p = $this->register($this->training);
        $url = route('my-trainings.evaluation.store', [$p, 2]);
        $barrier = EvaluationService::BARRIERS[2];
        $low = ['ratings' => [$this->ana->id => $this->rating(4, 'Ok')], 'application_commitment' => 3];
        $this->logIn($p);

        $this->post($url, $this->answers($low))->assertSessionHasErrors('application_barriers');
        $this->post($url, $this->answers($low + ['application_barriers' => ['Other']]))->assertSessionHasErrors('application_barriers.0');
        $this->post($url, $this->answers($low + ['application_barriers' => [$barrier]]))->assertSessionHasNoErrors();
        $this->assertSame([$barrier], Evaluation::query()->sole()->application_barriers);

        $results = app(EvaluationService::class)->results($this->training);
        $this->assertSame(3.5, $results['sections'][3]['average']);
        $this->assertSame(['None'], $results['sections'][0]['comments']);
        $this->assertSame(1, $results['barriers'][2]['count']);

        $this->post($url, $this->answers(['ratings' => $low['ratings'], 'application_barriers' => [$barrier]]))->assertSessionHasNoErrors();
        $this->assertNull(Evaluation::query()->sole()->application_barriers);
    }

    public function test_hrd_reads_the_results_and_nobody_else_does(): void
    {
        [$a, $b] = [$this->register($this->training, ['status_training' => Participant::TRAINING_COMPLETED]), $this->register($this->training, ['status_training' => Participant::TRAINING_COMPLETED])];
        $this->logIn($a)->post(route('my-trainings.evaluation.store', [$a, 2]), $this->answers(['ratings' => [$this->ana->id => $this->rating(4, 'Too fast')]]));
        // Taken off the training afterwards: the rating stays.
        $this->assign([[$this->ben, [2]]]);

        $this->actingAs($this->hrdAdmin(['username' => 'reader']));
        $this->get(route('evaluations.index', $this->training))->assertInertia(fn ($page) => $page
            ->where('results.speakers.0.name', 'Ana Reyes')
            ->where('results.speakers.0.average', 4)
            ->where('results.speakers.0.comments', ['Too fast'])
            ->where('results.speakers.1.count', 0)
            ->where('results.days', [['day' => 2, 'asked' => 2, 'answered' => 0]])
            ->has('assigned', 1));
        $this->get(route('speakers.show', $this->ana))->assertInertia(fn ($page) => $page->where('overall.count', 1)->where('trainings.0.id', $this->training->id));
        $this->get(route('speakers.index'))->assertInertia(fn ($page) => $page->has('speakers', 2)->where('speakers.0.average', 4));
        $this->get(route('evaluations.codes', $this->training))->assertInertia(fn ($page) => $page->has('codes', 1)->where('codes.0.url', route('evaluate', [$this->training, 2])));
        $this->get(route('certificates.index', $this->training))->assertInertia(fn ($page) => $page->has('unfinishedEvaluations', 2)->where('unfinishedEvaluations.0.days', 'Day 2'));
        $this->assertDatabaseHas('audit_log', ['action' => 'TRAINING_SPEAKERS_CHANGED']);

        $this->actingAs($this->fieldOffice('DOH'));
        foreach ([route('evaluations.index', $this->training), route('evaluations.codes', $this->training), route('speakers.index'), route('speakers.show', $this->ana), route('choose.evaluations')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->put(route('evaluations.assign', $this->training), ['speakers' => []])->assertForbidden();
        $this->get(route('certificates.index', $this->training))->assertInertia(fn ($page) => $page->has('unfinishedEvaluations', 0));
    }

    public function test_the_speaker_list(): void
    {
        $this->actingAs($this->hrdAdmin(['username' => 'editor']));

        $this->post(route('speakers.store'), ['name' => 'Ana Reyes', 'active' => true])->assertSessionHasErrors('name');
        $this->post(route('speakers.store'), ['name' => 'Carla Diaz', 'position' => 'Director', 'active' => true])->assertSessionHasNoErrors();
        $this->put(route('speakers.update', $this->ana), ['name' => 'Ana Reyes', 'active' => false])->assertSessionHasNoErrors();

        // Still offered where she already speaks, and nowhere new.
        $row = ['speaker_id' => $this->ana->id, 'topic' => '', 'days' => [1]];
        $this->put(route('evaluations.assign', $this->training), ['speakers' => [$row]])->assertSessionHasNoErrors();
        $this->put(route('evaluations.assign', $this->training(['name' => 'Another'])), ['speakers' => [$row]])->assertSessionHasErrors('speakers.0.speaker_id');
        $this->put(route('evaluations.assign', $this->training), ['speakers' => [['days' => [9]] + $row]])->assertSessionHasErrors('speakers.0.days.0');
        $this->put(route('evaluations.assign', $this->training), ['speakers' => [['days' => []] + $row]])->assertSessionHasErrors('speakers.0.days');
    }
}
