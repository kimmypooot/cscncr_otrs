<?php

namespace App\Http\Requests;

/**
 * Editing a collecting officer.
 *
 * Same three columns and the same bounds as adding one, plus one extra input
 * that does not exist on the create form: `rewrite_references`.
 *
 * `participants.collecting_officer` holds the officer's NAME, printed on the
 * receipt. Renaming an officer here does not follow through to it, so a rename
 * can leave participant rows naming somebody this table no longer lists — which
 * has already happened to 896 rows via the legacy delete endpoint.
 * CollectingOfficerService refuses such a rename unless this flag says, in so
 * many words, "also correct the receipts". It is never defaulted on: the
 * cascade rewrites payment history on up to 1,645 participant rows for the
 * busiest officer, and that must be a decision somebody made, not a side
 * effect of fixing a job title.
 */
class UpdateCollectingOfficerRequest extends StoreCollectingOfficerRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'rewrite_references' => ['nullable', 'boolean'],
        ]);
    }

    public function rewriteReferences(): bool
    {
        return $this->boolean('rewrite_references');
    }
}
