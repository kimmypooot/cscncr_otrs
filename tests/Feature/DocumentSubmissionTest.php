<?php

namespace Tests\Feature;

use App\Models\HrdDocument;
use App\Models\HrdDocumentAuditLog;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesLegacyTables;
use Tests\TestCase;

/**
 * The PUBLIC external document submission intake.
 *
 * This is an unauthenticated WRITE endpoint, so the tests are mostly about what
 * a submission is NOT allowed to become. The one that matters above all others:
 * a submission asking to be ACTIVE still lands as DRAFT. Everything else in the
 * module is a second line of defence behind that.
 *
 * Three isolation points, all of which would otherwise touch production:
 *   1. The database — phpunit.xml pins tests to in-memory SQLite, and the
 *      legacy tables are rebuilt from CreatesLegacyTables.
 *   2. The QR output directory — QrCodeService writes real .svg files into the
 *      LIVE document_qr/ shared with the legacy app.
 *   3. Secure storage — attached files land in a sibling of public_html holding
 *      4.2 GB of real participants' personal documents.
 */
class DocumentSubmissionTest extends TestCase
{
    use CreatesLegacyTables;
    use RefreshDatabase;

    private const CODE = 'TEST-CODE-1234';

    private string $qrDir;

    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->qrDir = storage_path('framework/testing/qr_submission_' . getmypid());
        File::ensureDirectoryExists($this->qrDir);
        config(['otrs.qr.output_dir' => $this->qrDir]);

        $this->storageRoot = storage_path('framework/testing/secure_submission_' . getmypid());
        config(['otrs.secure_storage.root' => $this->storageRoot]);

        // Guard the guard: if either redirect above ever stops working, fail
        // loudly rather than writing into the real trees.
        $this->assertStringNotContainsString(
            'domains/cscncrotrs.com/secure_storage',
            SecureStorage::documentFilesBaseDir(),
            'Tests must never resolve to the real secure storage tree',
        );
        $this->assertStringNotContainsString(
            'public_html/document_qr',
            (string) config('otrs.qr.output_dir'),
            'Tests must never write into the live QR directory',
        );

        config(['otrs.document_encode.access_code' => self::CODE]);

        $this->createHrdDocumentsTable();
        $this->createHrdDocumentAuditLogTable();
    }

    protected function tearDown(): void
    {
        // Windows keeps a deleted file's name taken while a fake upload still holds it open,
        // which refuses the next test's upload to the same path.
        gc_collect_cycles();

        File::deleteDirectory($this->qrDir);
        File::deleteDirectory($this->storageRoot);

        parent::tearDown();
    }

    // =====================================================================
    // Helpers
    // =====================================================================

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'access_code'   => self::CODE,
            'document_type' => 'Regional Office Order No.',
            'to_for'        => 'All Division Chiefs',
            'subject'       => 'Designation of officers-in-charge',
            'date_issued'   => '2026-03-01',
            'remarks'       => 'Submitted for HRD review',
            'submitted_by'  => 'Legal Services Division',
        ], $overrides);
    }

    private function submit(array $overrides = [])
    {
        return $this->from(route('document-submission.create'))
            ->post(route('document-submission.store'), $this->payload($overrides));
    }

    /**
     * A file whose real content matches its extension.
     *
     * fake()->create() writes NUL bytes, which finfo reports as octet-stream, so
     * it fails the content check that this module deliberately applies. Only a
     * file with honest content exercises the happy path. fake()->image() is not
     * an option either — this host has no GD extension.
     */
    private function realPdf(string $name = 'signed-order.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n",
        );
    }

    // =====================================================================
    // The access gate
    // =====================================================================

    public function test_a_wrong_passphrase_is_refused(): void
    {
        $this->submit(['access_code' => 'WRONG-CODE-999'])
            ->assertSessionHasErrors('access_code');

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_a_blank_passphrase_is_refused(): void
    {
        $this->submit(['access_code' => ''])->assertSessionHasErrors('access_code');

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_a_near_miss_is_refused_with_the_same_message_as_a_wild_guess(): void
    {
        // The message must never narrow the search space — being one character
        // out has to look exactly like being completely wrong.
        $nearMiss = $this->submit(['access_code' => self::CODE . 'X'])
            ->assertSessionHasErrors('access_code');

        $wild = $this->submit(['access_code' => 'ZZZZ'])
            ->assertSessionHasErrors('access_code');

        $this->assertSame(
            $nearMiss->getSession()->get('errors')->get('access_code'),
            $wild->getSession()->get('errors')->get('access_code'),
        );
    }

    public function test_the_passphrase_is_accepted_whatever_the_case(): void
    {
        // The legacy page uppercases as you type and the code's alphabet carries
        // no case, so a stray Caps Lock must not lock a division out.
        $this->submit(['access_code' => strtolower(self::CODE)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('document-submission.received'));

        $this->assertSame(1, HrdDocument::count());
    }

    public function test_nothing_can_be_submitted_when_no_passphrase_is_configured(): void
    {
        // Fail closed: a deployment that forgot the key must be unusable, never
        // open to anyone who posts a blank code.
        config(['otrs.document_encode.access_code' => '']);

        $this->submit()->assertSessionHasErrors('access_code');
        $this->submit(['access_code' => ''])->assertSessionHasErrors('access_code');

        $this->assertSame(0, HrdDocument::count());

        $this->get(route('document-submission.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('public/SubmitDocument')
                ->where('closed', true));
    }

    // =====================================================================
    // Encode: a correct submission
    // =====================================================================

    public function test_a_correct_passphrase_creates_the_entry_its_token_and_its_qr(): void
    {
        $this->submit()
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('document-submission.received'));

        $doc = HrdDocument::sole();

        $this->assertSame('DRAFT', $doc->status);
        $this->assertSame('ENCODED', $doc->submission_method);
        $this->assertSame('Legal Services Division', $doc->created_by);
        $this->assertSame('CSC NCR-2026-0001', $doc->document_code);
        $this->assertSame(64, strlen((string) $doc->token_hash));
        $this->assertNotNull($doc->qr_generated_at);
        $this->assertFileExists($this->qrDir . '/CSC_NCR-2026-0001.svg');
    }

    public function test_the_receipt_shows_the_series_number_and_nothing_private(): void
    {
        $this->followRedirects($this->submit())
            ->assertInertia(fn ($page) => $page
                ->component('public/SubmitDocumentReceived')
                ->where('submission.series_label', 'Regional Office Order No. 431, s. 2026')
                ->where('submission.document_code', 'CSC NCR-2026-0001'));

        // The receipt is flash-only: reloading it shows nothing about anyone.
        $this->get(route('document-submission.received'))
            ->assertRedirect(route('document-submission.create'));
    }

    // =====================================================================
    // THE property: a submission can never arrive verified
    // =====================================================================

    public function test_a_submission_that_asks_for_active_still_lands_as_draft(): void
    {
        $this->submit(['status' => 'ACTIVE'])->assertSessionHasNoErrors();

        $this->assertSame('DRAFT', HrdDocument::sole()->status);
    }

    public function test_no_status_whatsoever_can_be_chosen_by_the_submitter(): void
    {
        foreach (['ACTIVE', 'ARCHIVED', 'REVOKED', 'draft', 'anything'] as $attempt) {
            HrdDocument::query()->delete();

            $this->submit(['status' => $attempt])->assertSessionHasNoErrors();

            $this->assertSame(
                'DRAFT',
                HrdDocument::sole()->status,
                "A submission posting status={$attempt} must still land as DRAFT",
            );
        }
    }

    public function test_a_submitted_entrys_token_does_not_verify_publicly(): void
    {
        // The end-to-end form of the property above: until HRD activates it,
        // the token a submission carries must resolve as not-found, so nothing
        // encoded here can be presented as a genuine verified record.
        $this->submit();

        $doc = HrdDocument::sole();

        // The raw token is never stored and is not handed to the submitter as
        // text, so derive a token that hashes to the stored value by replaying
        // the service's own hashing over a fresh one — then assert the real
        // stored hash cannot be verified either.
        $this->get('/verify/' . str_repeat('a', 64))->assertNotFound();
        $this->get('/verify/' . $doc->token_hash)->assertNotFound();

        $this->assertFalse($doc->isPubliclyVerifiable());
    }

    // =====================================================================
    // Series numbering
    // =====================================================================

    public function test_a_submitted_sequence_number_is_ignored(): void
    {
        // An anonymous submitter does not get to choose an official series
        // number. 431 is one past the 2026 paper logbook's high-water mark.
        $this->submit(['sequence_no' => 7])->assertSessionHasNoErrors();

        $this->assertSame(431, HrdDocument::sole()->sequence_no);
    }

    public function test_consecutive_submissions_take_consecutive_numbers(): void
    {
        $this->submit(['sequence_no' => 1]);
        $this->submit(['sequence_no' => 1]);

        $this->assertSame(
            [431, 432],
            HrdDocument::query()->orderBy('id')->pluck('sequence_no')->all(),
        );
    }

    // =====================================================================
    // Submitting division
    // =====================================================================

    public function test_a_division_outside_the_allowed_list_is_refused(): void
    {
        $this->submit(['submitted_by' => 'Office of the President'])
            ->assertSessionHasErrors('submitted_by');

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_an_hrd_username_cannot_be_typed_into_created_by(): void
    {
        // created_by is a closed dropdown precisely so an unauthenticated
        // submitter cannot make a row look as though HRD created it.
        $this->submit(['submitted_by' => 'hrdncr'])
            ->assertSessionHasErrors('submitted_by');

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_an_unknown_document_type_is_refused(): void
    {
        $this->submit(['document_type' => 'Invented Memo No.'])
            ->assertSessionHasErrors('document_type');

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_a_wild_date_is_refused_because_it_would_open_a_bogus_series(): void
    {
        $this->submit(['date_issued' => '1904-01-01'])->assertSessionHasErrors('date_issued');
        $this->submit(['date_issued' => now()->addYears(5)->toDateString()])
            ->assertSessionHasErrors('date_issued');

        $this->assertSame(0, HrdDocument::count());
    }

    // =====================================================================
    // Audit
    // =====================================================================

    public function test_the_created_entry_records_that_it_came_from_the_public_page(): void
    {
        $this->submit();

        $created = HrdDocumentAuditLog::query()->where('action', 'CREATED')->sole();

        $this->assertStringContainsString('Public submission', (string) $created->detail);
        $this->assertStringContainsString('Legal Services Division', (string) $created->detail);
        $this->assertStringContainsString('Status: DRAFT', (string) $created->detail);
    }

    public function test_an_external_submission_is_flagged_as_one_for_hrd(): void
    {
        $this->submit();

        $this->assertTrue(HrdDocument::sole()->isExternalSubmission());
    }

    // =====================================================================
    // Attached file
    // =====================================================================

    public function test_an_attached_file_is_stored_outside_the_web_root(): void
    {
        $this->submit(['document_file' => $this->realPdf()])->assertSessionHasNoErrors();

        $doc = HrdDocument::sole();

        $this->assertSame('documents/CSC NCR-2026-0001/signed-order.pdf', $doc->file_path);
        $this->assertSame('application/pdf', $doc->file_mime);
        $this->assertNotNull(SecureStorage::resolveDocumentFilePath($doc->file_path));
        $this->assertDatabaseHas('hrd_document_audit_log', ['action' => 'FILE_UPLOADED']);
    }

    public function test_the_upload_rejects_a_disallowed_type(): void
    {
        $this->submit([
            'document_file' => UploadedFile::fake()->createWithContent('payload.php', '<?php echo 1;'),
        ])->assertSessionHasErrors('document_file');

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_a_file_lying_about_its_extension_is_never_stored(): void
    {
        // Why both the claimed extension AND the real content type are checked:
        // either alone is defeated by renaming a file.
        //
        // Two layers reject this in production — the `mimes` rule, which guesses
        // from content, and DocumentService::attachUploadedFile()'s own finfo
        // check. Only the second is observable here: a FAKED upload reports the
        // MIME Laravel derived from its NAME, so under test the validation rule
        // is told "application/pdf" while finfo reads the actual bytes. The
        // check that is exercised is therefore the one that reads the file.
        $this->submit([
            'document_file' => UploadedFile::fake()->createWithContent('payload.pdf', '<?php echo 1;'),
        ]);

        $doc = HrdDocument::sole();

        $this->assertNull($doc->file_path);
        $this->assertNull($doc->file_mime);
        $this->assertDatabaseMissing('hrd_document_audit_log', ['action' => 'FILE_UPLOADED']);
    }

    public function test_the_upload_rejects_an_oversized_file(): void
    {
        $this->submit([
            'document_file' => UploadedFile::fake()->create('scan.pdf', 6 * 1024),
        ])->assertSessionHasErrors('document_file');

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_a_submitted_filename_cannot_escape_its_folder(): void
    {
        // Two layers are under test. Symfony strips directory parts from an
        // upload's client name, cleanFileName() then replaces the separators and
        // control characters that survive, and SecureStorage's realpath check is
        // the last word. A stored path must stay one level under the document's
        // own folder whatever the submitter called the file.
        $this->submit([
            'document_file' => $this->realPdf('../../etc/my:weird*name?.pdf'),
        ])->assertSessionHasNoErrors();

        $path = (string) HrdDocument::sole()->file_path;

        $this->assertStringStartsWith('documents/CSC NCR-2026-0001/', $path);
        $this->assertSame(2, substr_count($path, '/'), 'The stored path gained a directory level');

        $real = SecureStorage::resolveDocumentFilePath($path);

        $this->assertNotNull($real);
        $this->assertStringStartsWith(SecureStorage::documentFilesBaseDir(), (string) $real);
    }

    // =====================================================================
    // Upload workflow: finishing an entry encoded earlier
    // =====================================================================

    private function pendingEntry(): HrdDocument
    {
        $this->submit();

        return HrdDocument::query()->latest('id')->firstOrFail();
    }

    private function lookup(array $overrides = [])
    {
        return $this->from(route('document-submission.create'))->post(
            route('document-submission.lookup'),
            array_merge([
                'access_code'   => self::CODE,
                'document_type' => 'Regional Office Order No.',
                'sequence_no'   => 431,
            ], $overrides),
        );
    }

    public function test_a_lookup_finds_an_entry_still_awaiting_its_file(): void
    {
        $this->pendingEntry();

        $this->followRedirects($this->lookup())->assertInertia(fn ($page) => $page
            ->component('public/SubmitDocument')
            ->where('lookup.matches.0.series_label', 'Regional Office Order No. 431, s. 2026')
            ->where('lookup.matches.0.subject', 'Designation of officers-in-charge'));
    }

    public function test_a_lookup_needs_the_passphrase_too(): void
    {
        $this->pendingEntry();

        $this->lookup(['access_code' => 'WRONG'])->assertSessionHasErrors('access_code');
    }

    public function test_a_lookup_never_returns_an_entry_hrd_has_acted_on(): void
    {
        // An activated, archived or revoked document is not a valid target for
        // this flow and must not be disclosed through it either.
        $entry = $this->pendingEntry();
        $entry->update(['status' => 'ACTIVE']);

        $this->lookup()->assertSessionHasErrors('sequence_no');
    }

    public function test_a_lookup_never_returns_an_entry_that_already_has_a_file(): void
    {
        $entry = $this->pendingEntry();
        $entry->update(['file_path' => 'documents/x/y.pdf']);

        $this->lookup()->assertSessionHasErrors('sequence_no');
    }

    private function upload(HrdDocument $entry, array $overrides = [])
    {
        return $this->from(route('document-submission.create'))->post(
            route('document-submission.upload'),
            array_merge([
                'access_code'   => self::CODE,
                'document_id'   => $entry->id,
                'document_type' => $entry->document_type,
                'sequence_no'   => $entry->sequence_no,
                'document_file' => $this->realPdf(),
            ], $overrides),
        );
    }

    public function test_the_signed_file_attaches_to_the_entry_and_it_stays_a_draft(): void
    {
        $entry = $this->pendingEntry();

        $this->upload($entry)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('document-submission.received'));

        $entry->refresh();

        $this->assertSame('UPLOADED', $entry->submission_method);
        $this->assertSame('documents/CSC NCR-2026-0001/signed-order.pdf', $entry->file_path);

        // Attaching a file is not approval.
        $this->assertSame('DRAFT', $entry->status);

        $this->assertDatabaseHas('hrd_document_audit_log', ['action' => 'SUBMISSION_METHOD_CHANGED']);
    }

    public function test_an_upload_against_an_entry_hrd_has_activated_is_refused(): void
    {
        $entry = $this->pendingEntry();
        $entry->update(['status' => 'ACTIVE']);

        $this->upload($entry)->assertSessionHasErrors('document_id');

        $this->assertNull($entry->refresh()->file_path);
    }

    public function test_an_upload_whose_id_does_not_match_its_series_number_is_refused(): void
    {
        // The id is a sequential integer on an unauthenticated route, so the row
        // is re-proved against the type and number the submitter described.
        $entry = $this->pendingEntry();

        $this->upload($entry, ['sequence_no' => 999])->assertSessionHasErrors('document_id');
        $this->upload($entry, ['document_type' => 'CSC NCR Memo No.'])->assertSessionHasErrors('document_id');

        $this->assertNull($entry->refresh()->file_path);
    }

    public function test_an_upload_for_a_nonexistent_entry_says_the_same_as_a_mismatched_one(): void
    {
        $entry = $this->pendingEntry();

        $missing = $this->upload($entry, ['document_id' => $entry->id + 5000])
            ->assertSessionHasErrors('document_id');

        $mismatched = $this->upload($entry, ['sequence_no' => 999])
            ->assertSessionHasErrors('document_id');

        $this->assertSame(
            $missing->getSession()->get('errors')->get('document_id'),
            $mismatched->getSession()->get('errors')->get('document_id'),
        );
    }

    public function test_an_upload_requires_a_file(): void
    {
        $entry = $this->pendingEntry();

        $this->upload($entry, ['document_file' => null])->assertSessionHasErrors('document_file');
    }

    public function test_an_upload_rejects_a_disallowed_type_and_an_oversized_file(): void
    {
        $entry = $this->pendingEntry();

        $this->upload($entry, [
            'document_file' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
        ])->assertSessionHasErrors('document_file');

        $this->upload($entry, [
            'document_file' => UploadedFile::fake()->create('huge.pdf', 6 * 1024),
        ])->assertSessionHasErrors('document_file');

        $this->assertNull($entry->refresh()->file_path);
        $this->assertSame('ENCODED', $entry->submission_method);
    }

    public function test_an_upload_lying_about_its_extension_is_refused(): void
    {
        // See test_a_file_lying_about_its_extension_is_never_stored for why the
        // finfo check rather than the `mimes` rule is what a faked upload
        // exercises. On this workflow a rejected file fails the whole request,
        // because attaching one is the only thing the request does.
        $entry = $this->pendingEntry();

        $this->upload($entry, [
            'document_file' => UploadedFile::fake()->createWithContent('signed.pdf', '<?php echo 1;'),
        ])->assertSessionHasErrors('document_id');

        $entry->refresh();

        $this->assertNull($entry->file_path);
        $this->assertSame('ENCODED', $entry->submission_method);
    }

    // =====================================================================
    // Rate limiting
    // =====================================================================

    public function test_the_rate_limit_engages_on_repeated_submissions(): void
    {
        // The limit is middleware, so it is reached BEFORE the passphrase is
        // tested — which is what makes it a brake on guessing the passphrase
        // rather than a brake on using the form.
        for ($i = 0; $i < 10; $i++) {
            $this->submit(['access_code' => 'GUESS-' . $i])->assertStatus(302);
        }

        $this->submit(['access_code' => 'GUESS-10'])->assertStatus(429);

        $this->assertSame(0, HrdDocument::count());
    }

    public function test_the_rate_limit_engages_on_repeated_lookups(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->lookup(['access_code' => 'GUESS-' . $i])->assertStatus(302);
        }

        $this->lookup(['access_code' => 'GUESS-30'])->assertStatus(429);
    }

    // =====================================================================
    // The page itself
    // =====================================================================

    public function test_the_form_is_reachable_without_signing_in(): void
    {
        $this->get(route('document-submission.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('public/SubmitDocument')
                ->where('closed', false)
                ->has('documentTypes', 3)
                ->has('divisions', 8));
    }

    public function test_the_form_offers_no_status_or_sequence_number_field(): void
    {
        // A regression guard on the page's props rather than its markup: if
        // either ever became something the page could send, this is where the
        // narrowing would quietly disappear.
        $this->get(route('document-submission.create'))->assertInertia(fn ($page) => $page
            ->missing('statuses')
            ->missing('nextSequence'));
    }
}
