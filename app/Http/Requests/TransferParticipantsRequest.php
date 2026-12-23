<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Moving registrations to another programme.
 *
 * The target programme is validated as existing here; whether it has room is
 * decided inside the transaction, against the locked row, because a check made
 * out here would be stale by the time the seats actually move.
 */
class TransferParticipantsRequest extends FormRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'participant_ids'   => ['required', 'array', 'min:1', 'max:200'],
            'participant_ids.*' => ['integer', 'min:1'],
            'training_id'       => ['required', 'integer', 'exists:trainings,id'],
        ];
    }

    /** @return list<int> */
    public function participantIds(): array
    {
        return array_values(array_unique(array_map(
            intval(...),
            $this->validated()['participant_ids'],
        )));
    }
}
