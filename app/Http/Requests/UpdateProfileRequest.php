<?php

namespace App\Http\Requests;

use App\Models\Participant;
use App\Models\ParticipantProfile;

/** The registration form's own rules, for the fields a participant may change. */
class UpdateProfileRequest extends RegisterParticipantRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $email = (string) $this->session()->get('participant_email');
        $fields = ParticipantProfile::FIELDS;

        // Before the first registration there is no record for HRD to correct,
        // so the name is still the participant's to enter.
        if ($email !== '' && ! Participant::query()->registeredWith($email)->exists()) {
            $fields = [...ParticipantProfile::NAMES, ...$fields];

            if (ParticipantProfile::valuesFor($email) === []) {
                $fields[] = 'radioPersonal';
            }
        }

        return array_intersect_key(parent::rules(), array_flip($fields));
    }
}
