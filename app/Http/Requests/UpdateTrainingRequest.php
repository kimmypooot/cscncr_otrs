<?php

namespace App\Http\Requests;

/**
 * Editing a programme.
 *
 * `name` is still accepted here even though it is frozen once anyone has
 * registered, because the freeze depends on the row, not on the request: a
 * programme with no registrations may be renamed freely. TrainingService is
 * what refuses the rename, and it refuses it with a field-level validation
 * error on `name` so the form says which input is the problem.
 *
 * The reason is the join. `participants` has NO training_id — it stores the
 * programme's NAME, copied at registration time — so renaming a programme
 * detaches every registration already made under the old name.
 */
class UpdateTrainingRequest extends TrainingRequest
{
}
