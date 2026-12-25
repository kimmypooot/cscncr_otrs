<?php

namespace Tests\Feature;

use App\Enums\CertificateType;
use App\Models\IssuedCertificate;
use App\Services\CertificateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** What the QR code on a certificate shows to anyone who scans it. */
class CertificateVerificationTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->prepareCertificateStorage();
        $this->setUpOffice();

        Schema::create('hrd_documents', function (Blueprint $table) {
            $table->increments('id');
            $table->string('document_code', 40)->nullable();
            $table->string('token_hash', 64)->nullable();
            $table->string('document_type', 100);
            $table->unsignedSmallInteger('series_year')->nullable();
            $table->unsignedInteger('sequence_no')->nullable();
            $table->string('to_for');
            $table->string('subject');
            $table->date('date_issued');
            $table->string('issuing_office', 150)->default('Civil Service Commission - National Capital Region');
            $table->string('issuing_unit', 150)->default('Human Resource Division');
            $table->string('status', 20)->default('DRAFT');
            $table->string('submission_method', 20)->default('ENCODED');
            $table->text('remarks')->nullable();
            $table->string('revoke_reason')->nullable();
            $table->string('qr_path')->nullable();
            $table->dateTime('qr_generated_at')->nullable();
            $table->string('file_path', 500)->nullable();
            $table->string('file_original_name')->nullable();
            $table->string('file_mime', 100)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->string('updated_by', 64)->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hrd_document_audit_log', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('document_id')->nullable();
            $table->string('action', 30);
            $table->string('actor', 64)->nullable();
            $table->string('detail', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        RateLimiter::clear('verify:127.0.0.1');
        $this->training();
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    private function issued(CertificateType $type = CertificateType::Completion): IssuedCertificate
    {
        return app(CertificateService::class)->issueFor($this->participant(), $type, 'Zoom', 24, 'Technical', $this->hrdAdmin());
    }

    public function test_it_shows_these_details_and_no_others(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $certificate = $this->issued();

        $this->get('/verify/' . $certificate->token)->assertOk()->assertInertia(fn ($page) => $page
            ->component('verify/Certificate')
            ->where('certificate', [
                'name'      => 'JUAN D. SANTOS',
                'type'      => 'Certificate of Completion',
                'number'    => 'CSCNCR-2026-00001',
                'training'  => 'Records Management Course',
                'dates'     => '2–4 March 2026',
                'issued_on' => '10 March 2026',
            ]));
        $this->assertSame(1, DB::table('hrd_document_audit_log')->where('action', 'VERIFY_SUCCESS')->where('detail', 'Certificate CSCNCR-2026-00001')->count());
    }

    public function test_it_still_verifies_after_the_registration_is_deleted(): void
    {
        $certificate = $this->issued();
        $certificate->participant?->delete();

        $this->get('/verify/' . $certificate->token)->assertOk()
            ->assertInertia(fn ($page) => $page->where('certificate.name', 'JUAN D. SANTOS'));
    }

    public function test_an_appearance_or_unknown_code_is_not_found_and_is_logged(): void
    {
        $this->get('/verify/' . $this->issued(CertificateType::Appearance)->token)->assertNotFound();
        $this->get('/verify/' . str_repeat('a', 64))->assertNotFound();

        $this->assertSame(2, DB::table('hrd_document_audit_log')->where('action', 'VERIFY_NOT_FOUND')->count());
    }
}
