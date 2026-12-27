<?php

namespace Tests\Feature;

use App\Models\HrdDocument;
use App\Models\StaffUser;
use App\Services\DocumentService;
use App\Services\SecureStorage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Write side: creation, editing and the lifecycle transitions.
 *
 * Two isolation points matter here, and both are easy to get wrong:
 *
 *   1. The database. phpunit.xml pins tests to in-memory SQLite; the legacy
 *      tables are rebuilt below because no Laravel migration owns them.
 *   2. The QR output directory. QrCodeService writes real .svg files, and its
 *      configured destination is the LIVE document_qr/ shared with the legacy
 *      app. setUp() redirects it into storage/framework/testing — without that,
 *      running this suite would litter the production QR directory.
 */
class DocumentWriteTest extends TestCase
{
    use CreatesStaffUsers;
    use RefreshDatabase;

    private string $qrDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->qrDir = storage_path('framework/testing/qr');
        File::ensureDirectoryExists($this->qrDir);
        config(['otrs.qr.output_dir' => $this->qrDir]);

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
            $table->string('activated_by', 64)->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->string('archived_by', 64)->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->string('revoked_by', 64)->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->string('restored_by', 64)->nullable();
            $table->dateTime('restored_at')->nullable();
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
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->qrDir);

        parent::tearDown();
    }

    private function actingAsHrd(): StaffUser
    {
        $user = $this->hrdAdmin();
        $this->actingAs($user);

        return $user;
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'document_type' => 'Regional Office Order No.',
            'to_for'        => 'All Division Chiefs',
            'subject'       => 'Reassignment of personnel',
            'date_issued'   => '2026-03-01',
            'remarks'       => 'Internal note',
            'sequence_no'   => '',
            'status'        => 'ACTIVE',
        ], $overrides);
    }

    // =====================================================================
    // CREATE
    // =====================================================================

    public function test_creating_a_document_also_creates_its_code_token_and_qr(): void
    {
        $this->actingAsHrd();

        $this->post('/admin/documents', $this->validPayload())->assertRedirect();

        $doc = HrdDocument::sole();

        $this->assertSame('ACTIVE', $doc->status);
        $this->assertSame('CSC NCR-2026-0001', $doc->document_code);
        $this->assertNotNull($doc->token_hash);
        $this->assertSame(64, strlen($doc->token_hash));
        $this->assertNotNull($doc->qr_path);
        $this->assertNotNull($doc->qr_generated_at);
        $this->assertFileExists($this->qrDir . '/CSC_NCR-2026-0001.svg');
    }

    public function test_the_raw_token_is_shown_once_and_then_gone(): void
    {
        $this->actingAsHrd();

        $redirect = $this->post('/admin/documents', $this->validPayload());
        $doc = HrdDocument::sole();

        // First view: the token is present and hashes to the stored value.
        $response = $this->followRedirects($redirect);
        $response->assertInertia(function ($page) use ($doc) {
            $token = $page->toArray()['props']['oneTimeToken'];
            $this->assertNotNull($token);
            $this->assertSame($doc->token_hash, hash('sha256', $token));
        });

        // Second view: gone, because only the hash was ever stored.
        $this->get("/admin/documents/{$doc->id}")
            ->assertInertia(fn ($page) => $page->where('oneTimeToken', null));
    }

    public function test_the_generated_token_actually_resolves_on_the_public_page(): void
    {
        $this->actingAsHrd();

        $redirect = $this->post('/admin/documents', $this->validPayload());

        $token = null;
        $this->followRedirects($redirect)->assertInertia(function ($page) use (&$token) {
            $token = $page->toArray()['props']['oneTimeToken'];
        });

        // Log out first: the public page must work with no session at all.
        auth()->logout();

        $this->get("/verify/{$token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('verify/Show')
                ->where('document.status', 'ACTIVE'));
    }

    public function test_a_blank_sequence_number_is_auto_assigned_from_the_floor(): void
    {
        $this->actingAsHrd();

        $this->post('/admin/documents', $this->validPayload(['sequence_no' => '']));

        // 430 is the paper logbook's high-water mark for this 2026 series.
        $this->assertSame(431, HrdDocument::sole()->sequence_no);
    }

    public function test_a_manual_sequence_number_is_accepted_below_the_floor(): void
    {
        // Backfilling a historical record is exactly why manual entry exists, so
        // the floor must not apply to it.
        $this->actingAsHrd();

        $this->post('/admin/documents', $this->validPayload(['sequence_no' => '12']))->assertRedirect();

        $this->assertSame(12, HrdDocument::sole()->sequence_no);
    }

    public function test_a_colliding_sequence_number_is_a_field_error(): void
    {
        $this->actingAsHrd();

        $this->post('/admin/documents', $this->validPayload(['sequence_no' => '200']));
        $this->post('/admin/documents', $this->validPayload(['sequence_no' => '200']))
            ->assertSessionHasErrors('sequence_no');

        $this->assertSame(1, HrdDocument::count());
    }

    public function test_the_same_number_is_allowed_in_a_different_series(): void
    {
        $this->actingAsHrd();

        $this->post('/admin/documents', $this->validPayload(['sequence_no' => '200']));
        $this->post('/admin/documents', $this->validPayload([
            'sequence_no'   => '200',
            'document_type' => 'CSC NCR Memo No.',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, HrdDocument::count());
    }

    public function test_an_unknown_document_type_is_rejected(): void
    {
        $this->actingAsHrd();

        $this->post('/admin/documents', $this->validPayload(['document_type' => 'Invented Memo No.']))
            ->assertSessionHasErrors('document_type');

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_archived_cannot_be_chosen_as_a_starting_status(): void
    {
        $this->actingAsHrd();

        $this->post('/admin/documents', $this->validPayload(['status' => 'ARCHIVED']))
            ->assertSessionHasErrors('status');
    }

    public function test_creating_requires_authentication(): void
    {
        $this->post('/admin/documents', $this->validPayload())->assertRedirect('/login');

        $this->assertSame(0, HrdDocument::count());
    }

    // =====================================================================
    // UPDATE
    // =====================================================================

    public function test_editing_changes_the_editable_fields(): void
    {
        $this->actingAsHrd();
        $this->post('/admin/documents', $this->validPayload());
        $doc = HrdDocument::sole();

        $this->put("/admin/documents/{$doc->id}", [
            'to_for'      => 'Regional Director',
            'subject'     => 'Amended subject',
            'remarks'     => 'Updated note',
            'sequence_no' => $doc->sequence_no,
        ])->assertRedirect();

        $doc->refresh();
        $this->assertSame('Regional Director', $doc->to_for);
        $this->assertSame('Amended subject', $doc->subject);
    }

    public function test_editing_cannot_change_the_type_or_date(): void
    {
        // Together they pick the numbering series; changing either would orphan
        // the number already allocated.
        $this->actingAsHrd();
        $this->post('/admin/documents', $this->validPayload());
        $doc = HrdDocument::sole();

        $this->put("/admin/documents/{$doc->id}", [
            'to_for'        => $doc->to_for,
            'subject'       => $doc->subject,
            'sequence_no'   => $doc->sequence_no,
            'document_type' => 'CSC NCR Memo No.',
            'date_issued'   => '2030-01-01',
        ])->assertRedirect();

        $doc->refresh();
        $this->assertSame('Regional Office Order No.', $doc->document_type);
        $this->assertSame('2026-03-01', $doc->date_issued->toDateString());
    }

    public function test_changing_the_sequence_number_is_audited_separately(): void
    {
        $this->actingAsHrd();
        $this->post('/admin/documents', $this->validPayload());
        $doc = HrdDocument::sole();

        $this->put("/admin/documents/{$doc->id}", [
            'to_for'      => $doc->to_for,
            'subject'     => $doc->subject,
            'remarks'     => $doc->remarks,
            'sequence_no' => 777,
        ]);

        $this->assertDatabaseHas('hrd_document_audit_log', [
            'document_id' => $doc->id,
            'action'      => 'SEQUENCE_CHANGED',
            'detail'      => 'From 431 to 777',
        ]);
    }

    // =====================================================================
    // LIFECYCLE
    // =====================================================================

    private function documentWithStatus(string $status): HrdDocument
    {
        $this->actingAsHrd();
        $this->post('/admin/documents', $this->validPayload(['status' => 'DRAFT']));

        // latest(), not sole(): a test may create several documents, and
        // sole() does not filter soft-deleted rows either.
        $doc = HrdDocument::query()->latest('id')->firstOrFail();

        if ($status !== 'DRAFT') {
            $doc->update(['status' => $status]);
        }

        return $doc->refresh();
    }

    public function test_a_draft_can_be_activated(): void
    {
        $doc = $this->documentWithStatus('DRAFT');

        $this->post("/admin/documents/{$doc->id}/activate")->assertRedirect();

        $this->assertSame('ACTIVE', $doc->refresh()->status);
        $this->assertNotNull($doc->activated_at);
        $this->assertDatabaseHas('hrd_document_audit_log', ['action' => 'ACTIVATED']);
    }

    public function test_an_active_document_cannot_be_activated_again(): void
    {
        $doc = $this->documentWithStatus('ACTIVE');

        $this->post("/admin/documents/{$doc->id}/activate")->assertSessionHasErrors('status');

        $this->assertSame('ACTIVE', $doc->refresh()->status);
    }

    public function test_only_an_active_document_can_be_archived(): void
    {
        $draft = $this->documentWithStatus('DRAFT');
        $this->post("/admin/documents/{$draft->id}/archive")->assertSessionHasErrors('status');
        $this->assertSame('DRAFT', $draft->refresh()->status);

        $draft->update(['status' => 'ACTIVE']);
        $this->post("/admin/documents/{$draft->id}/archive")->assertRedirect();
        $this->assertSame('ARCHIVED', $draft->refresh()->status);
    }

    public function test_revoking_requires_a_reason(): void
    {
        $doc = $this->documentWithStatus('ACTIVE');

        $this->post("/admin/documents/{$doc->id}/revoke", ['revoke_reason' => ''])
            ->assertSessionHasErrors('revoke_reason');

        $this->assertSame('ACTIVE', $doc->refresh()->status);
    }

    public function test_an_active_document_can_be_revoked_with_a_reason(): void
    {
        $doc = $this->documentWithStatus('ACTIVE');

        $this->post("/admin/documents/{$doc->id}/revoke", ['revoke_reason' => 'Superseded by a later order'])
            ->assertRedirect();

        $doc->refresh();
        $this->assertSame('REVOKED', $doc->status);
        $this->assertSame('Superseded by a later order', $doc->revoke_reason);
        $this->assertDatabaseHas('hrd_document_audit_log', [
            'action' => 'REVOKED',
            'detail' => 'Superseded by a later order',
        ]);
    }

    public function test_a_draft_cannot_be_revoked(): void
    {
        $doc = $this->documentWithStatus('DRAFT');

        $this->post("/admin/documents/{$doc->id}/revoke", ['revoke_reason' => 'nope'])
            ->assertSessionHasErrors('status');
    }

    public function test_restoring_clears_the_revocation_reason(): void
    {
        // Otherwise a later revocation could inherit a stale reason from an
        // earlier one.
        $doc = $this->documentWithStatus('ACTIVE');
        $this->post("/admin/documents/{$doc->id}/revoke", ['revoke_reason' => 'Issued in error']);

        $this->post("/admin/documents/{$doc->id}/restore")->assertRedirect();

        $doc->refresh();
        $this->assertSame('ACTIVE', $doc->status);
        $this->assertNull($doc->revoke_reason);
    }

    public function test_an_active_document_cannot_be_restored(): void
    {
        $doc = $this->documentWithStatus('ACTIVE');

        $this->post("/admin/documents/{$doc->id}/restore")->assertSessionHasErrors('status');
    }

    // =====================================================================
    // DELETE
    // =====================================================================

    public function test_a_draft_can_be_soft_deleted(): void
    {
        $doc = $this->documentWithStatus('DRAFT');

        $this->delete("/admin/documents/{$doc->id}")->assertRedirect('/admin/documents');

        $this->assertNotNull($doc->refresh()->deleted_at);
        // The row survives — only the visibility filter changes.
        $this->assertDatabaseHas('hrd_documents', ['id' => $doc->id]);
    }

    public function test_an_activated_document_can_never_be_deleted(): void
    {
        // It had a token capable of resolving publicly, so someone may hold a
        // printed copy. Its verification history must stay answerable.
        foreach (['ACTIVE', 'ARCHIVED', 'REVOKED'] as $status) {
            $doc = $this->documentWithStatus($status);

            $this->delete("/admin/documents/{$doc->id}")->assertSessionHasErrors('status');

            $this->assertNull($doc->refresh()->deleted_at);

            $doc->forceFill(['deleted_at' => now()])->save();
        }
    }

    public function test_a_soft_deleted_document_is_gone_from_the_index_and_details(): void
    {
        $doc = $this->documentWithStatus('DRAFT');
        $this->delete("/admin/documents/{$doc->id}");

        $this->get('/admin/documents')->assertInertia(fn ($page) => $page->where('documents', []));
        $this->get("/admin/documents/{$doc->id}")->assertNotFound();
    }

    // =====================================================================
    // QR
    // =====================================================================

    public function test_the_qr_encodes_the_verification_url_and_carries_the_seal(): void
    {
        $this->actingAsHrd();
        $this->post('/admin/documents', $this->validPayload());

        $svg = File::get($this->qrDir . '/CSC_NCR-2026-0001.svg');

        // Level H plus the centre plate and seal — the geometry that keeps the
        // logo inside the error-correction budget.
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('data:image/png;base64,', $svg);
        $this->assertStringContainsString('stroke="#010483"', $svg);
        $this->assertGreaterThan(500, substr_count($svg, '<rect x='));
    }

    public function test_lifecycle_actions_require_authentication(): void
    {
        $doc = $this->documentWithStatus('DRAFT');
        auth()->logout();

        foreach (['activate', 'archive', 'restore'] as $action) {
            $this->post("/admin/documents/{$doc->id}/{$action}")->assertRedirect('/login');
        }

        $this->delete("/admin/documents/{$doc->id}")->assertRedirect('/login');

        $this->assertSame('DRAFT', $doc->refresh()->status);
        $this->assertNull($doc->deleted_at);
    }

    // =====================================================================
    // ATTACHED FILE AND QR REPLACEMENT
    // =====================================================================

    public function test_hrd_opens_the_attached_file_and_it_is_audited(): void
    {
        $root = storage_path('framework/testing/secure_storage_doc_' . getmypid());
        config(['otrs.secure_storage.root' => $root]);

        try {
            $user = $this->actingAsHrd();
            $this->post('/admin/documents', $this->validPayload());
            $doc = HrdDocument::sole();

            $this->get("/admin/documents/{$doc->id}/file")->assertNotFound();

            $path = "documents/{$doc->document_code}/signed.pdf";
            file_put_contents(SecureStorage::writeTargetForDocumentFile($path), '%PDF-1.4 test');
            $doc->update(['file_path' => $path, 'file_original_name' => 'signed.pdf']);

            $response = $this->get("/admin/documents/{$doc->id}/file")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertDatabaseHas('hrd_document_audit_log', [
                'document_id' => $doc->id, 'action' => 'FILE_DOWNLOADED', 'actor' => $user->username,
            ]);

            // A tampered path must not leave the storage folder.
            $doc->update(['file_path' => 'documents/../../../../../.env']);
            $this->get("/admin/documents/{$doc->id}/file")->assertNotFound();
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_only_hrd_reaches_the_file_and_the_qr_replacement(): void
    {
        $this->actingAsHrd();
        $this->post('/admin/documents', $this->validPayload());
        $doc = HrdDocument::sole();
        $hash = $doc->token_hash;

        $this->actingAs($this->fieldOffice());
        $this->get("/admin/documents/{$doc->id}/file")->assertForbidden();
        $this->post("/admin/documents/{$doc->id}/regenerate-qr")->assertForbidden();
        $this->assertSame($hash, $doc->refresh()->token_hash);
    }

    public function test_replacing_the_qr_retires_the_old_link(): void
    {
        $this->actingAsHrd();
        $old = $this->post('/admin/documents', $this->validPayload())->getSession()->get('raw_token');
        $doc = HrdDocument::sole();

        $new = $this->post("/admin/documents/{$doc->id}/regenerate-qr")
            ->assertRedirect("/admin/documents/{$doc->id}")
            ->getSession()->get('raw_token');

        $service = app(DocumentService::class);
        $this->assertNotSame($old, $new);
        $this->assertNull($service->findByToken($old));
        $this->assertSame($doc->id, $service->findByToken($new)?->id);
        $this->assertDatabaseHas('hrd_document_audit_log', ['document_id' => $doc->id, 'action' => 'QR_REGENERATED']);
    }
}
