<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Training;
use App\Services\ParticipantService;
use App\Services\TrainingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * HRD management of the training catalogue.
 *
 * Three properties carry this file, and each of them is something that has or
 * would have gone wrong:
 *
 *  1. THE PUBLISH GATE, IN BOTH DIRECTIONS. `trainings.status` is the only
 *     thing deciding what the public sees. A new programme must not be
 *     published (the legacy add_training.php hard-coded 'Active'), an edit must
 *     not publish (the legacy edit form had it as a dropdown), and publish and
 *     unpublish must actually move the public catalogue.
 *
 *  2. THE AUTHORISATION BOUNDARY. All 25 accounts in users_cscncr can sign in
 *     and 24 of them are field offices. Every route in this module must 403 for
 *     them — not just the list.
 *
 *  3. THE MISSING FOREIGN KEY. `participants` links to a programme by NAME
 *     only. Renaming a programme with registrations detaches them; deleting one
 *     leaves them pointing at nothing. Both are refused, and the refusals are
 *     tested from the HTTP boundary, not just at the service.
 */
class TrainingManagementTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createTrainingNamesTable();

        Schema::create('audit_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('action', 40);
            $table->string('entity_type', 40)->nullable();
            $table->string('entity_id', 64)->nullable();
            $table->string('actor', 64)->nullable();
            $table->string('actor_role', 40)->nullable();
            $table->string('detail', 500)->nullable();
            $table->text('before_json')->nullable();
            $table->text('after_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    // ----------------------------------------------------------- fixtures

    /**
     * A programme, UNPUBLISHED by default.
     *
     * Published rows are created explicitly and only ever in SQLite: the brief
     * forbids setting any existing programme Active against MySQL, since that
     * puts a real course on the real public site.
     */
    private function programme(array $overrides = []): Training
    {
        return Training::forceCreate(array_merge([
            'name'          => 'Records Management Course',
            'start_date'    => now()->addMonths(2)->toDateString(),
            'end_date'      => now()->addMonths(2)->addDays(2)->toDateString(),
            'link'          => '.',
            'deadline'      => now()->addMonth()->toDateString(),
            'location'      => 'Webinar Format',
            'fee'           => '3,200',
            'mode'          => 'Online',
            'special_event' => '',
            'status_trng'   => Training::CYCLE_ONGOING_REGISTRATION,
            'target'        => 'Records officers',
            'level'         => 'Technical',
            'slots'         => 25,
            'description'   => 'Handling of official records.',
            'status'        => Training::STATUS_UNPUBLISHED,
        ], $overrides));
    }

    /** A registration for a programme, linked the only way the schema allows: by name. */
    private function registration(Training $training, array $overrides = []): Participant
    {
        $row = [];

        foreach ([
            'fname', 'mname', 'lname', 'email', 'pwd', 'civilstatus', 'mobileno',
            'salary_grade', 'positiontitle', 'position_level', 'employment_status',
            'agency_unit', 'agency_name', 'sector', 'food_restrictions',
            'agency_address', 'home_address', 'civil_servant', 'orno', 'ordate',
            'collecting_officer', 'remarks', 'proof_file', 'day1_status',
            'day2_status', 'day3_status', 'day4_status', 'day5_status',
            'day1_file', 'day2_file', 'day3_file', 'day4_file', 'day5_file',
            'cert_file', 'timereg',
        ] as $column) {
            $row[$column] = '';
        }

        return Participant::forceCreate(array_merge($row, [
            'fname'               => 'JUAN',
            'lname'               => 'SANTOS',
            'email'               => 'juan@example.gov.ph',
            'age'                 => 35,
            'location'            => 'DOH',
            'radioPersonal'       => 'Yes',
            'radioCharge'         => 'Yes',
            'radioCert'           => 'Yes',
            'training'            => $training->name,
            'training_start_date' => $training->start_date?->toDateString(),
            'training_end_date'   => $training->end_date?->toDateString(),
            'date_training'       => 'March 02-04, 2026',
            'status'              => Participant::STATUS_PENDING,
            'status_training'     => Participant::TRAINING_NOT_COMPLETED,
        ], $overrides));
    }

    /** @return array<string,mixed> A complete, valid form payload. */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name'          => 'Records Management Course',
            'location'      => 'Webinar Format',
            'start_date'    => now()->addMonths(2)->toDateString(),
            'end_date'      => now()->addMonths(2)->addDays(2)->toDateString(),
            'deadline'      => now()->addMonth()->toDateString(),
            'mode'          => 'Online',
            'level'         => 'Technical',
            'pillar'        => 'Leadership',
            'status_trng'   => Training::CYCLE_ONGOING_REGISTRATION,
            'slots'         => 25,
            'fee'           => '3200',
            'target'        => 'Records officers',
            'description'   => 'Handling of official records.',
            'special_event' => false,
        ], $overrides);
    }

    private function auditRow(string $action): ?object
    {
        return DB::table('audit_log')->where('action', $action)->latest('id')->first();
    }

    // =====================================================================
    // THE PUBLISH GATE, IN BOTH DIRECTIONS
    // =====================================================================

    public function test_a_new_programme_is_not_published(): void
    {
        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes', $this->payload())
            ->assertRedirect();

        $training = Training::query()->firstOrFail();

        $this->assertSame(Training::STATUS_UNPUBLISHED, $training->status);
        $this->assertSame(0, Training::query()->published()->count());

        // And the public site agrees.
        $this->get('/trainings')->assertInertia(
            fn ($page) => $page->where('register', []),
        );
    }

    /**
     * The legacy create endpoint put `status = 'Active'` in its INSERT, so a
     * submitted form published straight to the public site. Even if a caller
     * sends the column by hand, it must not be honoured.
     */
    public function test_a_status_sent_with_the_create_form_is_ignored(): void
    {
        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes', $this->payload(['status' => 'Active']))
            ->assertRedirect();

        $this->assertSame(Training::STATUS_UNPUBLISHED, Training::query()->firstOrFail()->status);
    }

    public function test_publishing_puts_a_programme_on_the_public_catalogue(): void
    {
        $training = $this->programme(['name' => 'Gender Sensitivity Course']);

        $this->get('/trainings')->assertInertia(fn ($page) => $page->where('register', []));

        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes/' . $training->id . '/publish')
            ->assertSessionHasNoErrors();

        $this->assertTrue($training->refresh()->isPublished());

        $this->get('/trainings')->assertInertia(
            fn ($page) => $page->has('register', 1)
                ->where('register.0.name', 'Gender Sensitivity Course'),
        );

        $this->assertNotNull($this->auditRow('TRAINING_PUBLISHED'));
    }

    public function test_unpublishing_takes_it_back_off_and_keeps_its_registrations(): void
    {
        $training = $this->programme(['status' => Training::STATUS_PUBLISHED]);
        $this->registration($training);

        $this->get('/trainings')->assertInertia(fn ($page) => $page->has('register', 1));

        $this->actingAs($this->hrdAdmin(), 'web')
            ->delete('/admin/programmes/' . $training->id . '/publish')
            ->assertSessionHasNoErrors();

        $this->assertFalse($training->refresh()->isPublished());
        $this->get('/trainings')->assertInertia(fn ($page) => $page->where('register', []));

        // Withdrawing a programme is not cancelling it.
        $this->assertSame(1, Participant::query()->forTraining($training)->count());
        $this->assertNotNull($this->auditRow('TRAINING_UNPUBLISHED'));
    }

    /** An edit saves the record; it must not be able to move the publish gate. */
    public function test_editing_cannot_publish_or_unpublish(): void
    {
        $training = $this->programme();

        $this->actingAs($this->hrdAdmin(), 'web')
            ->put('/admin/programmes/' . $training->id, $this->payload([
                'location' => 'CSC NCR Training Room',
                'status'   => 'Active',
            ]))
            ->assertSessionHasNoErrors();

        $training->refresh();

        $this->assertSame('CSC NCR Training Room', $training->location);
        $this->assertSame(Training::STATUS_UNPUBLISHED, $training->status);
    }

    /**
     * The legacy screen ran `UPDATE trainings SET status='Inactive' WHERE
     * deadline <= CURDATE()` on every page view, so publishing an expired
     * programme there was undone the moment anyone opened the page. Refusing it
     * is the same outcome, said out loud.
     */
    public function test_a_programme_whose_deadline_has_passed_cannot_be_published(): void
    {
        $training = $this->programme(['deadline' => now()->subDay()->toDateString()]);

        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes/' . $training->id . '/publish')
            ->assertSessionHasErrors('status');

        $this->assertFalse($training->refresh()->isPublished());
    }

    public function test_allowing_late_registration_is_saved_audited_and_lets_it_be_published(): void
    {
        $training = $this->programme(['deadline' => now()->subDays(2)->toDateString()]);
        $this->actingAs($this->hrdAdmin(), 'web');

        $this->put('/admin/programmes/' . $training->id, $this->payload([
            'deadline' => now()->subDays(2)->toDateString(),
            'allow_late_registration' => true,
        ]))->assertSessionHasNoErrors();

        $this->assertTrue($training->refresh()->allow_late_registration);
        $this->assertStringContainsString('allow_late_registration', $this->auditRow('TRAINING_UPDATED')->after_json);

        $this->post('/admin/programmes/' . $training->id . '/publish')->assertSessionHasNoErrors();
        $this->assertTrue($training->refresh()->isPublished());
    }

    public function test_a_new_training_needs_a_pillar_but_an_older_one_can_be_edited_without(): void
    {
        $this->actingAs($this->hrdAdmin(), 'web');

        $this->post('/admin/programmes', $this->payload(['pillar' => '']))->assertSessionHasErrors('pillar');
        $this->post('/admin/programmes', $this->payload(['pillar' => 'Something else']))->assertSessionHasErrors('pillar');

        $this->post('/admin/programmes', $this->payload(['pillar' => 'Organizational Development & Strategic']))->assertSessionHasNoErrors();
        $this->assertSame('Organizational Development & Strategic', Training::query()->latest('id')->first()->pillar);

        $older = $this->programme(['name' => 'Older Course']);
        $this->put('/admin/programmes/' . $older->id, $this->payload(['name' => 'Older Course', 'pillar' => '']))->assertSessionHasNoErrors();
        $this->assertSame('', $older->refresh()->pillar);
    }

    /** The code is live before the column is, and saving must not break meanwhile. */
    public function test_trainings_can_be_saved_before_the_pillar_column_exists(): void
    {
        Schema::table('trainings', fn (Blueprint $table) => $table->dropColumn('pillar'));
        $this->actingAs($this->hrdAdmin(), 'web');

        $this->get('/admin/programmes/create')->assertInertia(fn ($page) => $page->where('vocabulary.pillars', []));
        $this->post('/admin/programmes', $this->payload(['pillar' => '']))->assertSessionHasNoErrors();
        $this->assertSame(1, Training::query()->count());
    }

    public function test_an_incomplete_programme_cannot_be_published(): void
    {
        $training = $this->programme(['slots' => 0, 'description' => '']);

        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes/' . $training->id . '/publish')
            ->assertSessionHasErrors('status');

        $this->assertFalse($training->refresh()->isPublished());
    }

    public function test_publishing_an_already_published_programme_is_refused(): void
    {
        $training = $this->programme(['status' => Training::STATUS_PUBLISHED]);

        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes/' . $training->id . '/publish')
            ->assertSessionHasErrors('status');
    }

    // =====================================================================
    // THE AUTHORISATION BOUNDARY
    // =====================================================================

    /**
     * Every route, not just the list.
     *
     * The `hrd` middleware runs before route-model binding on purpose, so a
     * field office cannot tell a real id from a missing one — both are 403.
     */
    public function test_a_field_office_gets_403_on_every_route(): void
    {
        $training = $this->programme();
        $office = $this->fieldOffice('DOH');

        $routes = [
            ['get', '/admin/programmes'],
            ['get', '/admin/programmes/create'],
            ['post', '/admin/programmes'],
            ['get', '/admin/programmes/' . $training->id . '/edit'],
            ['put', '/admin/programmes/' . $training->id],
            ['delete', '/admin/programmes/' . $training->id],
            ['post', '/admin/programmes/' . $training->id . '/publish'],
            ['delete', '/admin/programmes/' . $training->id . '/publish'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->actingAs($office, 'web')
                ->{$method}($uri, $method === 'get' ? [] : $this->payload())
                ->assertForbidden();
        }

        // Nothing was written, and in particular nothing was published.
        $this->assertSame(Training::STATUS_UNPUBLISHED, $training->refresh()->status);
        $this->assertSame(1, Training::query()->count());
    }

    public function test_an_anonymous_visitor_is_redirected_to_login(): void
    {
        $this->get('/admin/programmes')->assertRedirect('/login');
        $this->post('/admin/programmes', $this->payload())->assertRedirect('/login');
    }

    /**
     * The service re-checks the role itself.
     *
     * The middleware protects the ROUTE; a console command or a future
     * controller would not go through it.
     */
    public function test_the_service_refuses_a_field_office_even_without_the_middleware(): void
    {
        $training = $this->programme();
        $office = $this->fieldOffice('DOH');

        foreach (['publish', 'unpublish', 'delete'] as $action) {
            try {
                app(TrainingService::class)->{$action}($training, $office);
                $this->fail('TrainingService::' . $action . '() accepted a field office.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    // =====================================================================
    // RENAME: THERE IS NO training_id
    // =====================================================================

    public function test_a_programme_with_registrations_cannot_be_renamed(): void
    {
        $training = $this->programme();
        $this->registration($training);

        $this->actingAs($this->hrdAdmin(), 'web')
            ->put('/admin/programmes/' . $training->id, $this->payload(['name' => 'Renamed Course']))
            ->assertSessionHasErrors('name');

        // Neither side moved: the programme keeps its name and the registration
        // still resolves to it.
        $this->assertSame('Records Management Course', $training->refresh()->name);
        $this->assertSame(1, Participant::query()->forTraining($training)->count());
    }

    public function test_a_programme_with_no_registrations_can_be_renamed(): void
    {
        $training = $this->programme();

        $this->actingAs($this->hrdAdmin(), 'web')
            ->put('/admin/programmes/' . $training->id, $this->payload(['name' => 'Renamed Course']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed Course', $training->refresh()->name);
    }

    /**
     * Rescheduling is allowed and deliberately does NOT rewrite the dates
     * stored on existing registrations — those rows are the record of what each
     * person signed up for. The divergence goes into the audit entry instead.
     */
    public function test_rescheduling_does_not_rewrite_stored_registration_dates(): void
    {
        $training = $this->programme();
        $participant = $this->registration($training);
        $originalStart = $participant->training_start_date?->toDateString();

        $this->actingAs($this->hrdAdmin(), 'web')
            ->put('/admin/programmes/' . $training->id, $this->payload([
                'start_date' => now()->addMonths(6)->toDateString(),
                'end_date'   => now()->addMonths(6)->addDays(2)->toDateString(),
                'deadline'   => now()->addMonths(5)->toDateString(),
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame($originalStart, $participant->refresh()->training_start_date?->toDateString());

        $audit = $this->auditRow('TRAINING_UPDATED');
        $this->assertNotNull($audit);
        $this->assertStringContainsString('keep their stored dates', (string) $audit->detail);
    }

    // =====================================================================
    // DELETE
    // =====================================================================

    public function test_a_programme_with_registrations_cannot_be_deleted(): void
    {
        $training = $this->programme();
        $this->registration($training);

        $this->actingAs($this->hrdAdmin(), 'web')
            ->delete('/admin/programmes/' . $training->id)
            ->assertSessionHasErrors('status');

        $this->assertSame(1, Training::query()->count());
    }

    /**
     * Not a legacy rule — added here. Deleting a live catalogue entry would
     * withdraw it from the public in the same stroke as destroying it, and
     * unpublishing first is one reversible, separately audited click.
     */
    public function test_a_published_programme_cannot_be_deleted(): void
    {
        $training = $this->programme(['status' => Training::STATUS_PUBLISHED]);

        $this->actingAs($this->hrdAdmin(), 'web')
            ->delete('/admin/programmes/' . $training->id)
            ->assertSessionHasErrors('status');

        $this->assertSame(1, Training::query()->count());
    }

    public function test_an_empty_unpublished_programme_can_be_deleted_and_is_audited(): void
    {
        $training = $this->programme();

        $this->actingAs($this->hrdAdmin(), 'web')
            ->delete('/admin/programmes/' . $training->id)
            ->assertRedirect('/admin/programmes');

        $this->assertSame(0, Training::query()->count());

        $audit = $this->auditRow('TRAINING_DELETED');
        $this->assertNotNull($audit);
        // The snapshot has to outlive its subject: nothing else is left.
        $this->assertStringContainsString('Records Management Course', (string) $audit->before_json);
    }

    // =====================================================================
    // REGISTRATION COUNTS
    // =====================================================================

    public function test_the_list_reports_registration_counts(): void
    {
        $training = $this->programme();
        $this->registration($training);
        $this->registration($training, [
            'lname'  => 'REYES',
            'email'  => 'reyes@example.gov.ph',
            'status' => Participant::STATUS_PAID,
        ]);

        $this->actingAs($this->hrdAdmin(), 'web')
            ->get('/admin/programmes')
            ->assertInertia(
                fn ($page) => $page->component('programmes/Index')
                    ->has('programmes', 1)
                    ->where('programmes.0.registrations', 2)
                    ->where('programmes.0.paid', 1)
                    ->where('programmes.0.can_delete', false)
                    ->where('programmes.0.can_rename', false),
            );
    }

    /**
     * Twelve course names cover 31 trainings in production. The count, the list
     * it links to and certificate issuing must all mean the same run.
     */
    public function test_runs_sharing_a_name_keep_their_own_registrations(): void
    {
        $march = $this->programme(['name' => 'LACE', 'start_date' => '2026-03-02', 'end_date' => '2026-03-03']);
        $june = $this->programme(['name' => 'LACE', 'start_date' => '2026-06-01', 'end_date' => '2026-06-02']);
        $empty = $this->programme(['name' => 'LACE', 'start_date' => '2026-09-01', 'end_date' => '2026-09-02']);

        $inMarch = $this->registration($march, ['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-03']);
        foreach (range(1, 2) as $_) {
            $this->registration($june, ['training_start_date' => '2026-06-01', 'training_end_date' => '2026-06-02']);
        }

        $service = app(TrainingService::class);
        $counts = function () use ($service, $march, $june, $empty): array {
            $listed = $service->registrationCounts(Training::query()->get());

            return array_map(function (Training $t) use ($service, $listed): int {
                $this->assertSame($service->registrationCount($t), $listed[$t->id]['total'] ?? 0);

                return $service->registrationCount($t);
            }, [$march, $june, $empty]);
        };

        $this->assertSame([1, 2, 0], $counts());

        // Dates matching no run, as after a reschedule: shown everywhere, never lost.
        $inMarch->forceFill(['training_start_date' => '2026-02-02', 'training_end_date' => '2026-02-03'])->save();
        $this->assertSame([1, 3, 1], $counts());

        // Moving between two runs of the same course is a real transfer.
        $moved = app(ParticipantService::class)->transfer([$inMarch->id], $june->id, $this->hrdAdmin());
        $this->assertSame(1, $moved);
        $this->assertSame([0, 3, 0], $counts());

        // Back to March: only the run they left gets its seat back.
        $slots = fn (): array => array_map(fn (Training $t) => (int) $t->fresh()->slots, [$march, $june, $empty]);
        [$m, $j, $e] = $slots();
        app(ParticipantService::class)->transfer([$inMarch->id], $march->id, $this->hrdAdmin());
        $this->assertSame([$m - 1, $j + 1, $e], $slots());
    }

    // =====================================================================
    // FORM VALIDATION
    // =====================================================================

    public function test_the_form_enforces_its_closed_vocabularies_and_date_order(): void
    {
        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes', $this->payload([
                'mode'        => 'Telepathy',
                'level'       => 'Wizardry',
                'status_trng' => 'Whenever',
                'end_date'    => now()->addMonth()->toDateString(),
                'start_date'  => now()->addMonths(2)->toDateString(),
                'deadline'    => now()->addMonths(3)->toDateString(),
            ]))
            ->assertSessionHasErrors(['mode', 'level', 'status_trng', 'end_date', 'deadline']);

        $this->assertSame(0, Training::query()->count());
    }

    /** "₱3,200", "3,200" and "3200" are the same amount; one spelling is stored. */
    public function test_a_fee_is_normalised_to_one_spelling(): void
    {
        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes', $this->payload(['fee' => '₱3,200']))
            ->assertSessionHasNoErrors();

        $this->assertSame('3,200', Training::query()->firstOrFail()->fee);
    }

    /**
     * `trainings` is latin1_swedish_ki — a character with no latin1 form errors
     * the INSERT under strict mode instead of being mangled. Typographic
     * punctuation is folded; anything left is a field error, not a 500.
     */
    public function test_word_processor_punctuation_is_folded_and_unstorable_text_is_rejected(): void
    {
        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes', $this->payload([
                'description' => "The office\u{2019}s records \u{2013} in full",
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            "The office's records - in full",
            Training::query()->firstOrFail()->description,
        );

        $this->actingAs($this->hrdAdmin(), 'web')
            ->post('/admin/programmes', $this->payload([
                'name'        => 'Records Management 課程',
                'description' => 'Something else entirely.',
            ]))
            ->assertSessionHasErrors('name');
    }

    public function test_the_online_link_is_optional_checked_and_dropped_for_face_to_face(): void
    {
        $this->actingAs($this->hrdAdmin(), 'web');
        $this->post('/admin/programmes', $this->payload())->assertSessionHasNoErrors();
        $training = Training::query()->firstOrFail();

        // NOT NULL with no default, so "no link" is stored the way older rows have it.
        $this->assertSame('.', $training->link);
        $this->get("/admin/programmes/{$training->id}/edit")->assertInertia(fn ($page) => $page->where('programme.link', ''));

        foreach (['javascript:alert(1)', 'http://zoom.us/j/1', 'https://zoom.us/' . str_repeat('a', 254)] as $bad) {
            $this->put("/admin/programmes/{$training->id}", $this->payload(['link' => $bad]))->assertSessionHasErrors('link');
        }

        $this->put("/admin/programmes/{$training->id}", $this->payload(['link' => 'https://zoom.us/j/1?pwd=a']))->assertSessionHasNoErrors();
        $this->get("/admin/programmes/{$training->id}/edit")->assertInertia(fn ($page) => $page->where('programme.link', 'https://zoom.us/j/1?pwd=a'));

        $this->put("/admin/programmes/{$training->id}", $this->payload(['mode' => 'Face to Face', 'link' => 'https://zoom.us/j/1']))->assertSessionHasNoErrors();
        $this->assertSame('.', $training->fresh()->link);
    }

    public function test_the_create_form_offers_the_standing_name_list_as_suggestions(): void
    {
        DB::table('otrs_list_trainings')->insert([
            ['name' => 'Records Management Course', 'type' => 'Technical'],
        ]);

        $this->actingAs($this->hrdAdmin(), 'web')
            ->get('/admin/programmes/create')
            ->assertInertia(
                fn ($page) => $page->component('programmes/Form')
                    ->where('programme', null)
                    ->where('nameSuggestions', ['Records Management Course']),
            );
    }

    /*
     * ---------------------------------------------------------------------
     * NOT HERE: the strict-mode conformance check against the real schema.
     * ---------------------------------------------------------------------
     *
     * Ten columns on `trainings` are NOT NULL with no DEFAULT, and only MySQL
     * can confirm the INSERT names all of them — but this class uses
     * RefreshDatabase, so pointing it at MySQL with DB_CONNECTION=mysql would
     * MIGRATE AND WIPE THE PRODUCTION DATABASE the two applications share.
     *
     * That check therefore lives in SchemaConformanceTest, which carries no
     * RefreshDatabase trait for exactly this reason and reads information_schema
     * only. Do not move it back here, and do not run this file against MySQL.
     */

    // ------------------------------------------------------ suggested status

    /** Completing a training stops proof-of-payment uploads, so unpaid people must block it. */
    public function test_suggested_statuses_follow_dates_and_payments(): void
    {
        $past = ['start_date' => '2026-03-02', 'end_date' => '2026-03-03', 'deadline' => '2026-02-20'];
        $dates = ['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-03'];

        $unpaid = $this->programme(['name' => 'Unpaid', ...$past]);
        $this->registration($unpaid, ['status' => Participant::STATUS_PROMISSORY_NOTE, ...$dates]);
        $settled = $this->programme(['name' => 'Settled', ...$past]);
        $this->registration($settled, ['status' => Participant::STATUS_PAID, ...$dates]);
        $rescheduled = $this->programme(['name' => 'Rescheduled', ...$past]);
        $cancelled = $this->programme(['name' => 'Cancelled', 'status_trng' => Training::CYCLE_CANCELLED, ...$past]);
        $open = $this->programme(['name' => 'Open']);

        $all = [$unpaid->id, $settled->id, $rescheduled->id, $cancelled->id, $open->id];

        $this->actingAs($this->fieldOffice('DOH'))
            ->post(route('programmes.apply-status'), ['status' => Training::CYCLE_ACCEPTING_PAYMENTS, 'ids' => $all])
            ->assertForbidden();
        $this->assertSame(0, DB::table('audit_log')->where('action', 'TRAINING_STATUS_CHANGED')->count());

        $this->actingAs($this->hrdAdmin());

        // Every id is offered for Completed; only the settled one may take it.
        $this->post(route('programmes.apply-status'), ['status' => Training::CYCLE_COMPLETED, 'ids' => $all]);
        $this->post(route('programmes.apply-status'), ['status' => Training::CYCLE_ACCEPTING_PAYMENTS, 'ids' => $all]);

        $this->assertSame([
            Training::CYCLE_ACCEPTING_PAYMENTS, Training::CYCLE_COMPLETED, Training::CYCLE_ACCEPTING_PAYMENTS,
            Training::CYCLE_CANCELLED, Training::CYCLE_ONGOING_REGISTRATION,
        ], array_map(fn (int $id) => Training::findOrFail($id)->status_trng, $all));
        $this->assertSame(3, DB::table('audit_log')->where('action', 'TRAINING_STATUS_CHANGED')->count());
        $this->assertSame(0, Training::query()->published()->count());

        $this->post(route('programmes.apply-status'), ['status' => Training::CYCLE_CANCELLED, 'ids' => $all])
            ->assertSessionHasErrors('status');
    }
}
