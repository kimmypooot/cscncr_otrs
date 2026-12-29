<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\StaffUser;
use App\Models\Training;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** The payment panel beside a training's participant list. */
class PaymentPanelTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    private Training $training;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();
        $this->prepareCertificateStorage();
        $this->training = $this->training();
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    private function open(?Participant $person, ?StaffUser $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->hrdAdmin())
            ->get(route('participants.index', ['training' => $this->training, 'person' => $person?->id]))
            ->assertOk();
    }

    public function test_the_proof_opens_with_its_details_and_the_preview_stays_a_picture(): void
    {
        $stored = 'admin/hrd/outputs/T/pop.png';
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $png = "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 2, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress("\0abc")) . $chunk('IEND', '');
        file_put_contents(SecureStorage::writeTargetForOutput($stored), $png);
        $person = $this->participant(['proof_file' => $stored]);

        $proof = route('participants.file', [$person, 'proof']);
        $picture = route('participants.file', [$person, 'receipt']);
        $this->open($person)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('person.proof', ['url' => $proof, 'image' => $picture]));

        $this->assertStringStartsWith('%PDF-', $this->get($proof)->assertOk()->assertHeader('Content-Type', 'application/pdf')->streamedContent());
        $this->assertSame($png, $this->get($picture)->assertOk()->assertHeader('Content-Type', 'image/png')->streamedContent());

        $mine = $this->withSession(['participant_email' => $person->email])->get(route('my-trainings.file', [$person->id, 'proof']));
        $this->assertStringStartsWith('%PDF-', (string) $mine->assertOk()->getContent());

        // One that cannot be made into a PDF still opens.
        file_put_contents(SecureStorage::writeTargetForOutput($stored), 'broken');
        $this->assertSame('broken', $this->get($proof)->assertOk()->streamedContent());
    }

    public function test_the_panel_loads_one_persons_payment(): void
    {
        DB::table('collecting_officer')->insert(['name' => 'SAMPLE OFFICER', 'position' => 'Cashier', 'location' => 'DOH']);
        $person = $this->participant([
            'positiontitle' => 'Records Officer', 'orno' => '4821', 'ordate' => '2026-03-01',
            'collecting_officer' => 'SAMPLE OFFICER', 'proof_file' => 'admin/hrd/outputs/gone/pop.jpg',
        ]);

        $this->open($person)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('heading.name', 'Records Management Course')
            ->where('heading.start', '2026-03-02')
            ->where('heading.fee', '₱3,200')
            ->where('person', [
                'id' => $person->id, 'name' => $person->fullName(), 'position' => 'Records Officer',
                'office' => 'DOH', 'status' => 'Paid', 'free' => false, 'orno' => '4821', 'ordate' => '2026-03-01',
                'collecting_officer' => 'SAMPLE OFFICER',
                // Recorded, but the file is no longer on disk.
                'proof'    => ['url' => null, 'image' => null],
                'withdrawal' => null,
                'officers' => ['SAMPLE OFFICER'],
            ]));
    }

    public function test_the_panel_is_not_sent_unless_asked(): void
    {
        $this->participant();

        $this->open(null)->assertInertia(fn (AssertableInertia $page) => $page->has('participants.data', 1)->where('person', null));
    }

    /** The list still opens: a person just transferred away must not turn the page into an error. */
    public function test_a_field_office_cannot_open_another_offices_person(): void
    {
        $person = $this->participant(['lname' => 'Confidential', 'location' => 'MANILA']);

        $this->open($person, $this->fieldOffice('DOH'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', null))
            ->assertDontSee('Confidential');
    }

    public function test_a_person_from_another_training_is_not_found(): void
    {
        $person = $this->participant(['training' => 'Another Course']);

        $this->open($person)->assertInertia(fn (AssertableInertia $page) => $page->where('person', null));
    }

    public function test_saving_stays_on_the_same_person_and_filter(): void
    {
        $person = $this->participant(['status' => Participant::STATUS_PENDING]);
        $from = route('participants.index', ['training' => $this->training, 'q' => 'santos', 'person' => $person->id]);

        $this->actingAs($this->hrdAdmin())->from($from)
            ->post(route('participants.payment', $person), ['status' => 'Paid', 'orno' => '99'])
            ->assertRedirect($from);
    }
}
