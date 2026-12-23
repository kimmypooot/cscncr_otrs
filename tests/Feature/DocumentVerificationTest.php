<?php

namespace Tests\Feature;

use App\Models\HrdDocument;
use App\Models\HrdDocumentAuditLog;
use App\Services\DocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

/**
 * Covers the rules of the Document module that are expensive to rediscover and
 * damaging to get wrong — the ones about what the PUBLIC verification endpoint
 * will and will not resolve or disclose.
 *
 * `hrd_documents` and `hrd_document_audit_log` are owned by the legacy app and
 * are not created by any Laravel migration, so this test builds the shape it
 * needs in the in-memory SQLite database that phpunit.xml pins tests to. That
 * is deliberate: these tests must never run against the production MySQL the
 * app itself connects to, since the two tables there hold real issued
 * documents.
 */
class DocumentVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Mirror of the legacy schema, limited to the columns under test.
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
    }

    /** Creates a document and returns [model, rawToken]. */
    private function makeDocument(string $status, array $overrides = []): array
    {
        $service = app(DocumentService::class);
        $raw = $service->generateRawToken();

        $doc = HrdDocument::create(array_merge([
            'document_code'  => 'CSC NCR-2026-0001',
            'token_hash'     => $service->hashToken($raw),
            'document_type'  => 'Regional Office Order No.',
            'series_year'    => 2026,
            'sequence_no'    => 431,
            'to_for'         => 'All Division Chiefs',
            'subject'        => 'Reassignment of personnel',
            'date_issued'    => '2026-03-01',
            'status'         => $status,
            'remarks'        => 'Internal note that must never be public',
            'created_by'     => 'hrd.admin',
        ], $overrides));

        return [$doc, $raw];
    }

    public function test_an_active_document_resolves_by_its_raw_token(): void
    {
        [$doc, $raw] = $this->makeDocument('ACTIVE');

        $found = app(DocumentService::class)->findByToken($raw);

        $this->assertNotNull($found);
        $this->assertSame($doc->id, $found->id);
    }

    public function test_a_token_is_never_stored_in_raw_form(): void
    {
        [$doc, $raw] = $this->makeDocument('ACTIVE');

        $this->assertNotSame($raw, $doc->token_hash);
        $this->assertSame(hash('sha256', $raw), $doc->token_hash);

        // And it must not be serialisable into an Inertia prop by accident.
        $this->assertArrayNotHasKey('token_hash', $doc->fresh()->toArray());
    }

    public function test_a_malformed_token_never_queries_the_database(): void
    {
        $this->makeDocument('ACTIVE');

        \Illuminate\Support\Facades\DB::enableQueryLog();

        $this->assertNull(app(DocumentService::class)->findByToken('not-a-token'));
        $this->assertNull(app(DocumentService::class)->findByToken(str_repeat('A', 64)));

        $this->assertSame([], \Illuminate\Support\Facades\DB::getQueryLog());
    }

    public function test_a_draft_document_is_not_publicly_verifiable(): void
    {
        [$doc] = $this->makeDocument('DRAFT');

        $this->assertFalse($doc->isPubliclyVerifiable());
    }

    public function test_archived_and_revoked_documents_stay_publicly_verifiable(): void
    {
        [$archived] = $this->makeDocument('ARCHIVED', ['document_code' => 'CSC NCR-2026-0002', 'sequence_no' => 432]);
        [$revoked] = $this->makeDocument('REVOKED', ['document_code' => 'CSC NCR-2026-0003', 'sequence_no' => 433]);

        $this->assertTrue($archived->isPubliclyVerifiable());
        $this->assertTrue($revoked->isPubliclyVerifiable());
    }

    public function test_the_verify_page_shows_an_active_document(): void
    {
        [, $raw] = $this->makeDocument('ACTIVE');

        $this->get("/verify/{$raw}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('verify/Show')
                ->where('document.status', 'ACTIVE')
                ->where('document.subject', 'Reassignment of personnel'));
    }

    public function test_the_verify_page_never_discloses_private_fields(): void
    {
        [, $raw] = $this->makeDocument('ACTIVE');

        $this->get("/verify/{$raw}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->missing('document.remarks')
                ->missing('document.created_by')
                ->missing('document.updated_by')
                ->missing('document.token_hash')
                ->missing('document.file_path')
                ->missing('document.id'));
    }

    public function test_a_revoked_document_resolves_rather_than_404ing(): void
    {
        // Revocation must be distinguishable from "this token never existed",
        // otherwise presenting a revoked document looks the same as presenting
        // an unknown one.
        [, $raw] = $this->makeDocument('REVOKED');

        $this->get("/verify/{$raw}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('document.status', 'REVOKED'));
    }

    public function test_a_draft_token_resolves_as_not_found(): void
    {
        [, $raw] = $this->makeDocument('DRAFT');

        $this->get("/verify/{$raw}")
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('verify/NotFound'));
    }

    public function test_an_unknown_token_is_audited_with_no_document_id(): void
    {
        $this->get('/verify/' . str_repeat('a', 64))->assertNotFound();

        $entry = HrdDocumentAuditLog::where('action', 'VERIFY_NOT_FOUND')->latest('id')->first();

        $this->assertNotNull($entry);
        $this->assertNull($entry->document_id);
        $this->assertNull($entry->actor);
    }

    public function test_a_successful_verification_is_audited(): void
    {
        [$doc, $raw] = $this->makeDocument('ACTIVE');

        $this->get("/verify/{$raw}")->assertOk();

        $this->assertDatabaseHas('hrd_document_audit_log', [
            'document_id' => $doc->id,
            'action'      => 'VERIFY_SUCCESS',
            'actor'       => null,
        ]);
    }

    public function test_a_soft_deleted_document_does_not_resolve(): void
    {
        [$doc, $raw] = $this->makeDocument('ACTIVE');
        $doc->update(['deleted_at' => now()]);

        $this->assertNull(app(DocumentService::class)->findByToken($raw));
    }

    public function test_series_label_formats_with_a_padded_number(): void
    {
        [$doc] = $this->makeDocument('ACTIVE', ['sequence_no' => 15, 'series_year' => 2026]);

        $this->assertSame('Regional Office Order No. 015, s. 2026', $doc->seriesLabel());
    }

    public function test_series_label_is_null_without_a_number(): void
    {
        [$doc] = $this->makeDocument('ACTIVE', ['sequence_no' => null]);

        $this->assertNull($doc->seriesLabel());
    }

    public function test_auto_assigned_numbers_respect_the_paper_logbook_floor(): void
    {
        // The office's physical logbook had already reached 430 for this series
        // when the module went live, so the first auto-assigned number is 431 —
        // never 1, which would reissue numbers that exist on paper.
        $next = app(DocumentService::class)->nextSequenceNumber('Regional Office Order No.', 2026);

        $this->assertSame(431, $next);
    }

    public function test_the_floor_does_not_apply_to_an_unknown_series(): void
    {
        $next = app(DocumentService::class)->nextSequenceNumber('Other HRD Document', 2026);

        $this->assertSame(1, $next);
    }

    public function test_a_taken_sequence_number_is_detected(): void
    {
        [$doc] = $this->makeDocument('ACTIVE', ['sequence_no' => 500]);
        $service = app(DocumentService::class);

        $this->assertTrue($service->sequenceNumberTaken('Regional Office Order No.', 2026, 500));
        $this->assertFalse($service->sequenceNumberTaken('Regional Office Order No.', 2026, 501));

        // Editing the document that already owns the number must not collide
        // with itself.
        $this->assertFalse($service->sequenceNumberTaken('Regional Office Order No.', 2026, 500, $doc->id));
    }

    public function test_external_submissions_are_identified_by_created_by(): void
    {
        [$external] = $this->makeDocument('DRAFT', ['created_by' => 'Legal Services Division']);
        [$internal] = $this->makeDocument('DRAFT', ['created_by' => 'hrd.admin', 'sequence_no' => 999]);

        $this->assertTrue($external->isExternalSubmission());
        $this->assertFalse($internal->isExternalSubmission());
    }

    public function test_the_documents_index_requires_authentication(): void
    {
        $this->get('/documents')->assertRedirect('/login');
    }
}
