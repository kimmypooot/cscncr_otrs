<?php

namespace App\Http\Requests;

use App\Services\ParticipantService;

/** Correcting a person on all their registrations: nothing that belongs to one training. */
class UpdatePersonRequest extends UpdateParticipantRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return array_intersect_key(parent::rules(), array_flip(ParticipantService::PERSONAL));
    }
}
