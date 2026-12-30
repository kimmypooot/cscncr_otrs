<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a participant saved as their Profile Information, by email address.
 *
 * @property int $id
 * @property string $email
 * @property string|null $password
 * @property array<string, mixed> $data
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ParticipantProfile extends Model
{
    protected $guarded = [];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['data' => 'array', 'password' => 'hashed'];
    }

    public const NAMES = ['fname', 'mname', 'lname'];

    /** Everything on the registration form except the name, the email and the consents. */
    public const FIELDS = [
        'gender', 'pwd', 'birthdate', 'civilstatus', 'mobileno', 'salary_grade', 'positiontitle',
        'position_level', 'employment_status', 'agency_name', 'agency_unit', 'sector', 'location',
        'civil_servant', 'food_restrictions', 'agency_address', 'home_address',
    ];

    /**
     * The registration form's starting values: the latest registration, with the
     * saved profile over it. Once registered, the name is always the
     * registration's, so a correction made by HRD is not undone. Empty means
     * the address has no account yet.
     *
     * @return array<string,mixed>
     */
    public static function valuesFor(string $email): array
    {
        $latest = Participant::query()->registeredWith($email)->latest('id')->first();
        $saved = self::query()->where('email', $email)->value('data');

        // Blanks are left out so the form's own defaults apply: civil_servant, for
        // one, is '' on every legacy row and has no visible field to correct.
        return array_filter(array_merge(
            $latest?->only(self::FIELDS) ?? [],
            $saved ?? [],
            $latest?->only(self::NAMES) ?? [],
        ), filled(...));
    }

    /** `participants` keeps only the age, so it is worked out each time it is written there. */
    public static function ageFrom(string $birthdate): int
    {
        return (int) Carbon::parse($birthdate, 'Asia/Manila')->diffInYears(now('Asia/Manila'));
    }

    /**
     * Other accounts that seem to be the same person: same first and last name, same birthdate.
     *
     * Only the account's own person is compared. Colleagues registered under one
     * address share its account, and the birthdate saved there is not theirs.
     *
     * @return list<string> Their email addresses.
     */
    public static function duplicatesOf(Participant $participant): array
    {
        $email = mb_strtolower(trim((string) $participant->email));
        $name = self::nameKey($participant->only(self::NAMES));
        $mine = self::valuesFor($email);

        if (blank($mine['birthdate'] ?? null) || self::nameKey($mine) !== $name) {
            return [];
        }

        $emails = self::query()
            ->where('data->birthdate', $mine['birthdate'])
            ->where('email', '!=', $email)
            ->orderBy('email')
            ->get()
            ->map(fn (self $other): string => $other->email)
            ->filter(fn (string $other): bool => self::nameKey(self::valuesFor($other)) === $name)
            ->all();

        return array_values($emails);
    }

    /** @param  array<string, mixed>  $values */
    private static function nameKey(array $values): string
    {
        return mb_strtolower(trim((string) ($values['fname'] ?? '')) . '|' . trim((string) ($values['lname'] ?? '')));
    }

    public static function passwordHash(string $email): ?string
    {
        return self::query()->where('email', $email)->first()?->password;
    }

    /** Someone who came in through Google has no password and needs none. */
    public static function needsPassword(string $email): bool
    {
        return ! session('participant_google') && self::passwordHash($email) === null;
    }

    /** May come before any details: a new account sets its password first. */
    public static function setPassword(string $email, string $password): void
    {
        $profile = self::query()->firstOrNew(['email' => $email], ['data' => []]);
        $profile->password = $password;
        $profile->save();
    }

    /** Changes with the password, which is what ends the other sessions. */
    public static function sessionKey(string $email): string
    {
        $hash = self::passwordHash($email);

        return $hash === null ? '' : hash_hmac('sha256', $hash, (string) config('app.key'));
    }

    /** @param  array<string,mixed>  $data */
    public static function store(string $email, array $data): void
    {
        self::query()->updateOrCreate(
            ['email' => $email],
            ['data' => array_intersect_key($data, array_flip([...self::NAMES, ...self::FIELDS]))],
        );
    }
}
