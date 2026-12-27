<?php

namespace Tests\Feature;

use App\Enums\CertificateType;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Services\CertificateService;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/**
 * The training's Certificates page: who sees what, who may do what, and that a
 * request can never choose which file is served.
 */
class CertificateTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    private const FORM = ['type' => 'completion', 'venue' => 'Zoom', 'hours' => 24, 'hour_type' => 'Technical'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->prepareCertificateStorage();
        $this->setUpOffice();
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    private function issued(Participant $participant, CertificateType $type = CertificateType::Completion): IssuedCertificate
    {
        return app(CertificateService::class)->issueFor($participant, $type, 'Zoom', 24, 'Technical', $this->hrdAdmin());
    }

    public function test_the_list_can_be_searched_by_name(): void
    {
        $training = $this->training();
        $this->participant(['lname' => 'Abad']);
        $this->participant(['lname' => 'Bello']);

        $this->actingAs($this->hrdAdmin())->get(route('certificates.index', [$training, 'q' => 'bello']))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.q', 'bello')
                ->has('participants.data', 1)
                ->where('participants.data.0.name', 'BELLO, Juan D'));
    }

    public function test_the_list_shows_completed_participants_with_payment_and_certificates(): void
    {
        $training = $this->training();
        $paid = $this->participant(['lname' => 'Abad']);
        $this->participant(['lname' => 'Bello', 'status' => Participant::STATUS_PROMISSORY_NOTE]);
        $this->participant(['lname' => 'Cruz', 'status_training' => Participant::TRAINING_NOT_COMPLETED]);
        $certificate = $this->issued($paid);

        $response = $this->actingAs($this->hrdAdmin())->get(route('certificates.index', $training))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('certificates/Index')
                ->where('canIssue', true)
                ->where('types.0.notReady', null)
                ->where('venue', 'Zoom')
                ->has('types', 3)
                ->has('participants.data', 2)
                ->where('participants.data.0.name', 'ABAD, Juan D')
                ->where('participants.data.0.certificates', [['id' => $certificate->id, 'label' => 'Certificate of Completion', 'number' => 'CSCNCR-2026-00001']])
                ->where('participants.data.0.held', false)
                ->where('participants.data.1.payment', Participant::STATUS_PROMISSORY_NOTE)
                ->where('participants.data.1.held', true)
                ->where('participants.data.1.certificates', []));

        foreach (['juan@example.ph', $certificate->token, (string) $certificate->file_path] as $private) {
            $this->assertStringNotContainsString($private, str_replace('\\/', '/', (string) $response->getContent()));
        }
    }

    public function test_an_earlier_certificate_is_shown_and_still_opens(): void
    {
        $training = $this->training();
        $stored = 'admin/hrd/certificates/Old Course/2024-01-01/DELA CRUZ, MARIA-9.pdf';
        File::put(SecureStorage::writeTargetForCertificate($stored), '%PDF-1.4 legacy');
        $participant = $this->participant(['cert_file' => $stored]);

        $this->actingAs($this->fieldOffice('DOH'))->get(route('certificates.index', $training))
            ->assertInertia(fn ($page) => $page->where('participants.data.0.earlier', true)->where('canIssue', false));
        $this->assertSame('%PDF-1.4 legacy', $this->get(route('certificates.download', $participant))->assertOk()->streamedContent());
        $this->assertSame($stored, $participant->fresh()->cert_file);
    }

    public function test_hrd_issues_to_one_and_to_everyone(): void
    {
        $training = $this->training();
        $first = $this->participant(['lname' => 'Abad']);
        $this->participant(['lname' => 'Bello']);
        $this->actingAs($this->hrdAdmin());

        $this->post(route('certificates.store', $first), self::FORM)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, IssuedCertificate::query()->count());
        $this->assertSame('cscncr.hrd', DB::table('audit_log')->where('action', 'CERTIFICATE_GENERATED')->value('actor'));

        $this->post(route('certificates.generate', $training), self::FORM)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, IssuedCertificate::query()->count());
    }

    public function test_the_form_is_checked(): void
    {
        $this->training();
        $participant = $this->participant();
        $this->actingAs($this->hrdAdmin());

        $post = fn (array $change) => $this->post(route('certificates.store', $participant), array_merge(self::FORM, $change));
        $post(['type' => 'diploma'])->assertSessionHasErrors('type');
        $post(['venue' => ''])->assertSessionHasErrors('venue');
        $post(['venue' => 'Şehir'])->assertSessionHasErrors('venue');
        $post(['hours' => 0])->assertSessionHasErrors('hours');
        $post(['hours' => ''])->assertSessionHasErrors('hours');
        $post(['hour_type' => 'Whatever'])->assertSessionHasErrors('hour_type');
        $this->assertSame(0, IssuedCertificate::query()->count());

        $post(['type' => 'appearance', 'hours' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1, IssuedCertificate::query()->count());
    }

    public function test_a_field_office_sees_its_own_participants_and_cannot_issue(): void
    {
        $training = $this->training();
        $mine = $this->participant(['location' => 'DOH', 'lname' => 'Mine']);
        $this->participant(['location' => 'MANILA', 'lname' => 'Theirs']);
        $this->actingAs($this->fieldOffice('DOH'));

        $this->get(route('certificates.index', $training))->assertInertia(fn ($page) => $page
            ->has('participants.data', 1)->where('participants.data.0.name', 'MINE, Juan D')->where('canIssue', false));
        $this->post(route('certificates.store', $mine), self::FORM)->assertForbidden();
        $this->post(route('certificates.generate', $training), self::FORM)->assertForbidden();
        $this->assertSame(0, IssuedCertificate::query()->count());
    }

    public function test_a_file_opens_for_hrd_and_for_the_participants_office_now(): void
    {
        $this->training();
        $participant = $this->participant(['location' => 'DOH']);
        $certificate = $this->issued($participant);
        $url = route('certificates.file', $certificate);
        $doh = $this->fieldOffice('DOH');
        $manila = $this->fieldOffice('MANILA');

        $this->assertStringStartsWith('%PDF', $this->actingAs($doh)->get($url)->assertOk()->streamedContent());
        $this->assertSame('doh', DB::table('audit_log')->where('action', 'CERTIFICATE_DOWNLOADED')->value('actor'));
        $this->actingAs($manila)->get($url)->assertForbidden();

        $participant->forceFill(['location' => 'MANILA'])->save();
        $this->actingAs($manila)->get($url)->assertOk();
        $this->actingAs($doh)->get($url)->assertForbidden();

        $participant->delete();
        $this->actingAs($manila)->get($url)->assertForbidden();
        $this->actingAs($this->hrdAdmin())->get($url)->assertOk();
    }

    public function test_signing_in_is_required(): void
    {
        $training = $this->training();
        $participant = $this->participant();
        $certificate = $this->issued($participant);

        $this->get(route('certificates.index', $training))->assertRedirect();
        $this->post(route('certificates.generate', $training))->assertRedirect();
        $this->post(route('certificates.store', $participant))->assertRedirect();
        $this->get(route('certificates.download', $participant))->assertRedirect();
        $this->get(route('certificates.file', $certificate))->assertRedirect();
    }

    public function test_request_input_cannot_choose_the_file(): void
    {
        $this->training();
        $certificate = $this->issued($this->participant());
        File::put(SecureStorage::certificatesBaseDir() . '/secret.pdf', '%PDF-SECRET');

        $body = $this->actingAs($this->hrdAdmin())
            ->get(route('certificates.file', $certificate) . '?' . http_build_query(['file' => 'secret.pdf', 'path' => 'secret.pdf']))
            ->assertOk()->streamedContent();

        $this->assertStringNotContainsString('SECRET', $body);
    }

    public function test_a_tampered_or_missing_path_is_not_found(): void
    {
        File::put($this->root . '/outside.txt', 'DB_PASSWORD=...');
        $this->actingAs($this->hrdAdmin());

        $this->get(route('certificates.download', $this->participant(['cert_file' => 'admin/hrd/certificates/../outside.txt'])))->assertNotFound();
        $this->get(route('certificates.download', $this->participant()))->assertNotFound();
    }
}
