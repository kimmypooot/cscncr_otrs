<?php

namespace App\Http\Requests;

/**
 * Creating a programme.
 *
 * Identical to the edit rules; the difference is entirely in what the service
 * does with them. A new programme is always created UNPUBLISHED, which is where
 * this deliberately parts company with the legacy add_training.php — that
 * endpoint hard-coded `status` to 'Active' in its INSERT, so filling in the
 * "Publish Training" modal put a programme straight onto the public site with
 * no second step and nothing to undo it from.
 */
class StoreTrainingRequest extends TrainingRequest
{
}
