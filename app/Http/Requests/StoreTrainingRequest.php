<?php

namespace App\Http\Requests;

use App\Models\Training;
use Illuminate\Validation\Rule;

/**
 * Creating a programme.
 *
 * The edit rules, plus a required pillar. The other difference is in what the
 * service does with them. A new programme is always created UNPUBLISHED, which is where
 * this deliberately parts company with the legacy add_training.php — that
 * endpoint hard-coded `status` to 'Active' in its INSERT, so filling in the
 * "Publish Training" modal put a programme straight onto the public site with
 * no second step and nothing to undo it from.
 */
class StoreTrainingRequest extends TrainingRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'pillar' => [
                Training::availablePillars() === [] ? 'nullable' : 'required',
                Rule::in(Training::PILLARS),
            ],
        ];
    }
}
