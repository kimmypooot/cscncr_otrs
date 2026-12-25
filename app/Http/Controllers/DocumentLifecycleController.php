<?php

namespace App\Http\Controllers;

use App\Models\HrdDocument;
use App\Services\DocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Status transitions for a document.
 *
 * The permitted transitions, and nothing else:
 *
 *   DRAFT    --activate--> ACTIVE
 *   ACTIVE   --archive---> ARCHIVED
 *   ACTIVE   --revoke----> REVOKED   (reason required)
 *   ARCHIVED --revoke----> REVOKED   (reason required)
 *   ARCHIVED --restore---> ACTIVE
 *   REVOKED  --restore---> ACTIVE    (clears the revocation reason)
 *   DRAFT    --delete----> soft-deleted
 *
 * Every guard below re-checks the CURRENT status rather than trusting what the
 * client thought it was. Two admins on the same screen is the ordinary case, not
 * the exotic one.
 *
 * Hard delete is restricted to DRAFT. A document that ever reached ACTIVE had a
 * token capable of resolving publicly, so someone may be holding a printed copy;
 * its verification history must stay answerable and can only be archived or
 * revoked, never erased.
 */
class DocumentLifecycleController extends Controller
{
    public function __construct(private readonly DocumentService $documents)
    {
    }

    public function activate(Request $request, HrdDocument $document): RedirectResponse
    {
        $this->assertStatus($document, ['DRAFT'], 'Only a draft document can be activated.');

        $document->update([
            'status'       => 'ACTIVE',
            'activated_by' => $this->actor($request),
            'activated_at' => now(),
        ]);

        $this->documents->logAudit($document->id, 'ACTIVATED', $this->actor($request), null, false);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document activated and is now publicly verifiable.']);

        return back();
    }

    public function archive(Request $request, HrdDocument $document): RedirectResponse
    {
        $this->assertStatus($document, ['ACTIVE'], 'Only an active document can be archived.');

        $document->update([
            'status'      => 'ARCHIVED',
            'archived_by' => $this->actor($request),
            'archived_at' => now(),
        ]);

        $this->documents->logAudit($document->id, 'ARCHIVED', $this->actor($request), null, false);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document archived. It remains publicly verifiable.']);

        return back();
    }

    public function revoke(Request $request, HrdDocument $document): RedirectResponse
    {
        $this->assertStatus(
            $document,
            ['ACTIVE', 'ARCHIVED'],
            'Only an active or archived document can be revoked.',
        );

        $validated = $request->validate([
            'revoke_reason' => ['required', 'string', 'max:255'],
        ]);

        $document->update([
            'status'        => 'REVOKED',
            'revoke_reason' => $validated['revoke_reason'],
            'revoked_by'    => $this->actor($request),
            'revoked_at'    => now(),
        ]);

        $this->documents->logAudit(
            $document->id,
            'REVOKED',
            $this->actor($request),
            $validated['revoke_reason'],
            false,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document revoked.']);

        return back();
    }

    public function restore(Request $request, HrdDocument $document): RedirectResponse
    {
        $this->assertStatus(
            $document,
            ['ARCHIVED', 'REVOKED'],
            'Only an archived or revoked document can be restored.',
        );

        $from = $document->status;

        $document->update([
            'status'        => 'ACTIVE',
            'restored_by'   => $this->actor($request),
            'restored_at'   => now(),
            // Cleared so a later revocation cannot inherit a stale reason from
            // a previous one.
            'revoke_reason' => null,
        ]);

        $this->documents->logAudit($document->id, 'RESTORED', $this->actor($request), "From: {$from}", false);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document restored to Active.']);

        return back();
    }

    public function destroy(Request $request, HrdDocument $document): RedirectResponse
    {
        $this->assertStatus(
            $document,
            ['DRAFT'],
            'Only a draft document can be deleted. Archive or revoke a published document instead.',
        );

        // Soft delete. The row and its audit trail survive; every query in this
        // module filters on deleted_at.
        $document->update(['deleted_at' => now()]);

        $this->documents->logAudit($document->id, 'DELETED', $this->actor($request), null, false);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft document deleted.']);

        return redirect()->route('documents.index');
    }

    /**
     * @param  list<string>  $allowed
     *
     * @throws ValidationException
     */
    private function assertStatus(HrdDocument $document, array $allowed, string $message): void
    {
        abort_if($document->deleted_at !== null, 404);

        if (! in_array($document->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    /**
     * The acting HRD user, recorded as a username string because that is what
     * the legacy `*_by` columns hold and both apps still read them.
     */
    private function actor(Request $request): ?string
    {
        return $request->user()?->username;
    }
}
