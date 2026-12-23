<?php

namespace App\Http\Requests;

use App\Models\ParticipantProfile;

/** The registration form's own rules, for the fields a participant may change. */
class UpdateProfileRequest extends RegisterParticipantRequest
{
    public function rules(): array
    {
        return array_intersect_key(parent::rules(), array_flip(ParticipantProfile::FIELDS));
    }
}
