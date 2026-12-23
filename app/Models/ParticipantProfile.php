<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** What a participant saved as their Profile Information, by email address. */
class ParticipantProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    /** Everything on the registration form except the name, the email and the consents. */
    public const FIELDS = [
        'gender', 'pwd', 'age', 'civilstatus', 'mobileno', 'salary_grade', 'positiontitle',
        'position_level', 'employment_status', 'agency_name', 'agency_unit', 'sector', 'location',
        'civil_servant', 'food_restrictions', 'agency_address', 'home_address',
    ];

    /** False until ../migrations/2026-12-23_participant_profiles.sql has been run. */
    public static function available(): bool
    {
        return Schema::hasTable('participant_profiles');
    }

    /**
     * The registration form's starting values: the latest registration, with the
     * saved profile over it.
     *
     * @return array<string,mixed>
     */
    public static function valuesFor(string $email): array
    {
        $latest = Participant::query()->registeredWith($email)->latest('id')->first();
        $saved = self::available() ? self::query()->where('email', $email)->value('data') : null;

        // Blanks are left out so the form's own defaults apply: civil_servant, for
        // one, is '' on every legacy row and has no visible field to correct.
        return array_filter(array_merge(
            $latest?->only(['fname', 'mname', 'lname', ...self::FIELDS]) ?? [],
            $saved ?? [],
        ), filled(...));
    }

    /** @param  array<string,mixed>  $data */
    public static function store(string $email, array $data): void
    {
        if (self::available()) {
            self::query()->updateOrCreate(
                ['email' => $email],
                ['data' => array_intersect_key($data, array_flip(self::FIELDS))],
            );
        }
    }
}
