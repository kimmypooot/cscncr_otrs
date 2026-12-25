<?php

namespace Tests\Feature;

use App\Models\CertificateBatch;
use App\Models\IssuedCertificate;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** Certificates for a pasted list of names, who are not registered in OTRS. */
class CertificateListTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    private const FORM = [
        'type'          => 'completion',
        'training_name' => 'Ethics Course',
        'starts_on'     => '2026-04-06',
        'ends_on'       => '2026-04-07',
        'mode'          => 'Face to Face',
        'venue'         => 'Sample Hall',
        'hours'         => 16,
        'hour_type'     => 'Technical',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->prepareCertificateStorage();
        $this->setUpOffice();
        $this->actingAs($this->hrdAdmin());
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    /** @param  array<string, mixed>  $change */
    private function paste(string $people, array $change = []): TestResponse
    {
        return $this->post(route('certificate-lists.store'), [...self::FORM, 'people' => $people, ...$change]);
    }

    public function test_tabs_and_bars_both_separate_and_blank_lines_are_ignored(): void
    {
        $this->paste("Juan D. Santos\tClerk\tDepartment of Health\r\n\r\n  Ana Cruz | Nurse | City Hall \nPedro Reyes\n")->assertSessionHasNoErrors();

        $batch = CertificateBatch::query()->sole();
        $this->assertSame('cscncr.hrd', $batch->issued_by);
        $this->assertSame([
            ['JUAN D. SANTOS', 'Clerk', 'Department of Health', 'CSCNCR-2026-00001'],
            ['ANA CRUZ', 'Nurse', 'City Hall', 'CSCNCR-2026-00002'],
            ['PEDRO REYES', null, null, 'CSCNCR-2026-00003'],
        ], $batch->certificates->map(fn (IssuedCertificate $c) => [$c->recipient_name, $c->recipient_position, $c->recipient_agency, $c->number])->all());

        $first = $batch->certificates[0];
        $this->assertSame('6–7 April 2026', $first->date_text);
        $this->assertNull($first->participant_id);
        $this->assertStringStartsWith('%PDF', File::get((string) SecureStorage::resolveCertificatePath($first->file_path)));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'CERTIFICATE_LIST_ISSUED')->count());
    }

    public function test_a_bad_line_is_named_and_nothing_is_issued(): void
    {
        foreach ([
            "Juan Santos\n\n | Nurse | City Hall" => 'Line 3 has no name.',
            "Juan Santos\nAyşe Kaya"               => 'Line 2 has a character that cannot be printed on a certificate.',
            "\tNurse\tCity Hall"                  => 'Line 1 has no name.',
            'A | B | C | D'                        => 'Line 1 has more than a name, position and agency.',
            str_repeat('A', 255)                   => 'Line 1 is too long.',
        ] as $people => $message) {
            $this->paste((string) $people)->assertSessionHasErrors(['people' => $message]);
        }

        $this->assertSame([0, 0], [CertificateBatch::query()->count(), IssuedCertificate::query()->count()]);
    }

    public function test_the_limit_is_200_names(): void
    {
        $this->paste(implode("\n", array_fill(0, 201, 'Juan Santos')))->assertSessionHasErrors('people');
        $this->paste("\n \n")->assertSessionHasErrors('people');
        $this->assertSame(0, IssuedCertificate::query()->count());
    }

    public function test_the_details_are_checked(): void
    {
        $this->paste('Juan Santos', ['ends_on' => '2026-04-01'])->assertSessionHasErrors('ends_on');
        $this->paste('Juan Santos', ['mode' => 'Somewhere'])->assertSessionHasErrors('mode');
        $this->paste('Juan Santos', ['training_name' => ''])->assertSessionHasErrors('training_name');
        $this->paste('Juan Santos', ['type' => 'merged', 'mode' => 'Online'])->assertSessionHasErrors('type');
        $this->assertSame(0, IssuedCertificate::query()->count());
    }

    public function test_a_failure_leaves_no_rows_and_no_files(): void
    {
        $drawn = 0;
        IssuedCertificate::creating(function () use (&$drawn): void {
            if (++$drawn === 3) {
                throw new \RuntimeException('Disk full');
            }
        });

        $this->paste("A One\nB Two\nC Three")->assertStatus(500);

        $this->assertSame([0, 0], [CertificateBatch::query()->count(), IssuedCertificate::query()->count()]);
        $this->assertSame([], glob(SecureStorage::certificatesBaseDir() . '/issued/*'));
    }

    public function test_an_appearance_list_has_no_numbers(): void
    {
        $this->paste('Juan Santos', ['type' => 'appearance', 'hours' => '', 'hour_type' => ''])->assertSessionHasNoErrors();

        $this->assertNull(IssuedCertificate::query()->sole()->number);
    }

    public function test_the_pages_say_who_issued_what(): void
    {
        $this->paste("Juan Santos\nAna Cruz");
        $batch = CertificateBatch::query()->sole();

        $this->get(route('certificate-lists.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('certificates/Lists')
            ->where('batches.data.0.training', 'Ethics Course')
            ->where('batches.data.0.issuedBy', 'cscncr.hrd')
            ->where('batches.data.0.count', 2));
        $response = $this->get(route('certificate-lists.show', $batch))->assertOk()->assertInertia(fn ($page) => $page
            ->component('certificates/ListShow')->has('certificates', 2)->where('certificates.0.name', 'JUAN SANTOS'));
        $this->assertStringNotContainsString(IssuedCertificate::query()->first()->token, (string) $response->getContent());
    }

    public function test_a_field_office_is_refused_everywhere(): void
    {
        $this->paste('Juan Santos');
        $certificate = IssuedCertificate::query()->sole();
        $this->actingAs($this->fieldOffice('DOH'));

        $this->get(route('certificate-lists.index'))->assertForbidden();
        $this->paste('Ana Cruz')->assertForbidden();
        $this->get(route('certificate-lists.show', $certificate->certificate_batch_id))->assertForbidden();
        $this->get(route('certificates.file', $certificate))->assertForbidden();
        $this->get(route('certificates.zip', ['ids' => [$certificate->id]]))->assertForbidden();
    }

    public function test_a_lists_training_details_are_corrected_for_everyone_on_it(): void
    {
        $this->paste("Juan Santos\nAna Cruz");
        [$first, $second] = IssuedCertificate::query()->orderBy('id')->get()->all();
        $change = ['training_name' => 'Ethics Course 2', 'starts_on' => '2026-04-13', 'ends_on' => '2026-04-14', 'mode' => 'Hybrid'];

        $this->post(route('certificates.regenerate'), ['ids' => [$first->id], ...$change])->assertSessionHasErrors('training_name');
        $this->post(route('certificates.regenerate'), ['ids' => [$first->id, $second->id], 'starts_on' => '2026-05-01'])->assertSessionHasErrors('ends_on');
        $this->assertSame('Ethics Course', $first->fresh()->training_name);

        $this->post(route('certificates.regenerate'), ['ids' => [$first->id, $second->id], ...$change])->assertSessionHasNoErrors();

        foreach ([$first, $second] as $certificate) {
            $this->assertSame(['Ethics Course 2', '13–14 April 2026', 'Hybrid', $certificate->number], array_values($certificate->fresh()->only(['training_name', 'date_text', 'mode', 'number'])));
        }
        $this->assertSame('Ethics Course 2', CertificateBatch::query()->sole()->training_name);
        $this->assertSame('2026-04-14', CertificateBatch::query()->sole()->ends_on->toDateString());
    }

    public function test_a_list_certificate_is_corrected_but_not_emailed(): void
    {
        Mail::fake();
        $this->paste("Juan Santos\nAna Cruz");
        [$first, $second] = IssuedCertificate::query()->orderBy('id')->get()->all();

        $this->post(route('certificates.email'), ['ids' => [$first->id]])
            ->assertSessionHasErrors(['ids' => 'Certificates issued from a list have no email address.']);
        Mail::assertNothingSent();

        $names = ['recipient_name' => 'Juana Santos', 'recipient_position' => 'Nurse'];
        $this->post(route('certificates.regenerate'), ['ids' => [$first->id, $second->id], ...$names])->assertSessionHasErrors('recipient_name');
        $this->post(route('certificates.regenerate'), ['ids' => [$first->id], ...$names])->assertSessionHasNoErrors();

        $this->assertSame(['JUANA SANTOS', 'Nurse', $first->number], array_values($first->fresh()->only(['recipient_name', 'recipient_position', 'number'])));
        $this->assertSame('ANA CRUZ', $second->fresh()->recipient_name);
    }
}
