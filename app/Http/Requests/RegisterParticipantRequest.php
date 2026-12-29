<?php

namespace App\Http\Requests;

use App\Models\Training;
use App\Services\SupervisoryService;
use App\Support\SupervisoryRule;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation for a public training registration.
 *
 * Three jobs beyond ordinary field checking, each driven by the legacy table
 * this writes into:
 *
 *  - LENGTH LIMITS MATCH THE COLUMNS. `fname`/`lname`/`email` are
 *    varchar(64), most free text is varchar(254), `age` is int(2). Laravel
 *    runs strict, so an over-long value raises a database error rather than
 *    being truncated. Every max below mirrors its column so the participant
 *    gets a field-level message instead of a 500.
 *
 *  - LATIN1 NORMALISATION. The table is latin1_swedish_ci. Characters with no
 *    latin1 representation — curly quotes, en/em dashes, ellipses, all of
 *    which arrive routinely from Word and phone keyboards — would error under
 *    strict mode. The common ones are folded to their ASCII equivalents, and
 *    anything still unrepresentable is rejected with a message naming the
 *    field. Note that accented Latin letters, including the ñ common in
 *    Filipino names, ARE representable in latin1 and pass through unchanged.
 *
 *  - FORMATTING. Names and agency fields are stored uppercase and emails
 *    lowercase, matching all 22,866 existing rows.
 */
class RegisterParticipantRequest extends FormRequest
{
    /** Closed vocabularies, taken from the legacy form's own dropdowns. */
    public const GENDERS = ['Male', 'Female'];

    public const PWD_ANSWERS = ['Yes', 'No'];

    public const CIVIL_STATUSES = ['Single', 'Married', 'Widowed/Widower', 'Others'];

    public const SECTORS = ['NGA', 'GOCC', 'SUC', 'LWD', 'LGU', 'Non-Civil Servants', 'Others'];

    public const POSITION_LEVELS = [
        'First Level',
        'Second Level (Rank-and-File)',
        'Second Level (Supervisory)',
        'Third Level',
        'Others',
    ];

    public const EMPLOYMENT_STATUSES = [
        'Permanent', 'Casual', 'Contractual', 'Co-terminous', 'Elective',
        'Temporary', 'Job Order/Contract of Service', 'Presidential Appointee',
        'Others',
    ];

    /**
     * CSC field offices. Mirrors the legacy form's list, which is also the
     * `$allowedLocations` whitelist the legacy admin enforces.
     */
    public const LOCATIONS = [
        'HRD', 'HQ', 'CCG', 'DOH', 'MANILA', 'OP', 'DOST', 'PNP', 'DBP', 'GSIS',
        'MAKATI', 'NIA', 'UP', 'TESDA', 'PCC', 'BFP', 'DILG', 'DENR', 'DA',
        'BSP', 'DPWH', 'HRep', 'BIR', 'COA', 'DND',
    ];

    public const CIVIL_SERVANT_FLAGS = ['CS', 'Non-CS'];

    /** Free-text fields folded to latin1 and uppercased before validation. */
    private const UPPERCASED = [
        'fname', 'lname', 'mname', 'positiontitle', 'agency_name', 'agency_unit',
        'agency_address', 'home_address', 'food_restrictions', 'signature',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach ($this->all() as $key => $value) {
            $clean[$key] = is_string($value)
                ? self::foldToLatin1(trim(strip_tags($value)))
                : $value;
        }

        foreach (self::UPPERCASED as $field) {
            if (isset($clean[$field]) && is_string($clean[$field])) {
                $clean[$field] = mb_strtoupper($clean[$field]);
            }
        }

        if (isset($clean['email']) && is_string($clean['email'])) {
            $clean['email'] = mb_strtolower($clean['email']);
        }

        // Stored as a single initial and a full stop ("D."), matching every
        // existing row. Anything that is not a letter is discarded.
        if (isset($clean['mname']) && is_string($clean['mname'])) {
            $letters = preg_replace('/[^A-Z]/', '', mb_strtoupper($clean['mname']));
            $clean['mname'] = $letters === '' ? '' : substr($letters, 0, 1) . '.';
        }

        foreach (['mname', 'positiontitle', 'agency_name', 'agency_unit', 'agency_address', 'home_address', 'food_restrictions'] as $optional) {
            $clean[$optional] = $clean[$optional] ?? '';
        }

        // The programme comes from the URL, never the body. Submitting a
        // different training_id alongside a valid form must not be able to
        // redirect the registration to another programme.
        $clean['training_id'] = (int) $this->route('training');

        // A file left among the text answers counts as a failed upload.
        $this->replace(array_diff_key($clean, $this->allFiles()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // The programme is chosen by id and must still be published; the
            // service re-checks this under a row lock.
            'training_id' => [
                'required', 'integer',
                Rule::exists('trainings', 'id')->where('status', 'Active'),
            ],

            'fname' => ['required', 'string', 'max:64'],
            'lname' => ['required', 'string', 'max:64'],
            'mname' => ['nullable', 'string', 'max:64'],
            'email' => ['required', 'string', 'email:rfc', 'max:64'],

            'gender'      => ['required', Rule::in(self::GENDERS)],
            'pwd'         => ['required', Rule::in(self::PWD_ANSWERS)],
            'birthdate'   => [
                'required', 'date_format:Y-m-d',
                'before_or_equal:' . now('Asia/Manila')->subYears(18)->toDateString(),
                'after:' . now('Asia/Manila')->subYears(100)->toDateString(),
            ],
            'civilstatus' => ['required', Rule::in(self::CIVIL_STATUSES)],

            // Legacy rule: 11 digits beginning 09.
            'mobileno' => ['required', 'string', 'regex:/^09\d{9}$/'],

            // Either a grade of 1–33 or the literal 'N/A', which the legacy
            // form sets for private-sector and other non-civil-servant
            // registrants. Validated in withValidator below.
            'salary_grade' => ['required', 'string', 'max:12'],

            'positiontitle'     => ['nullable', 'string', 'max:254'],
            'position_level'    => ['required', Rule::in(self::POSITION_LEVELS)],
            'employment_status' => ['required', Rule::in(self::EMPLOYMENT_STATUSES)],
            'agency_name'       => ['nullable', 'string', 'max:254'],
            'agency_unit'       => ['nullable', 'string', 'max:254'],
            'sector'            => ['required', Rule::in(self::SECTORS)],
            'location'          => ['required', Rule::in(self::LOCATIONS)],
            'civil_servant'     => ['required', Rule::in(self::CIVIL_SERVANT_FLAGS)],

            'food_restrictions' => ['nullable', 'string', 'max:254'],
            'agency_address'    => ['nullable', 'string', 'max:254'],
            'home_address'      => ['nullable', 'string', 'max:254'],

            // All three consents must be given. 'accepted' would allow "1" or
            // "on"; the column stores the literal 'Yes'.
            'radioPersonal' => ['required', Rule::in(['Yes'])],
            'radioCharge'   => ['required', Rule::in(['Yes'])],
            'radioCert'     => ['required', Rule::in(['Yes'])],

            // Typed under the three consents. Kept in the audit log, as `participants` has no column for it.
            'signature' => ['bail', 'required', 'string', 'max:254', $this->isOwnName(...)],

            // Whether it is needed depends on the course and the salary grade: see withValidator.
            'supervisory_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:3072'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $grade = (string) $this->input('salary_grade');
            $blankAllowed = $grade === '' && ! $this->gradeRequired();

            if (! $blankAllowed && $grade !== 'N/A' && ! (ctype_digit($grade) && (int) $grade >= 1 && (int) $grade <= 33)) {
                $validator->errors()->add(
                    'salary_grade',
                    'Enter a salary grade from 1 to 33, or N/A if you are not a government employee.',
                );
            }

            if ($this->supervisoryRuleApplies()) {
                if (SupervisoryRule::refuses($grade)) {
                    $validator->errors()->add('salary_grade', 'This course is for Salary Grade ' . SupervisoryRule::minimum() . ' and above.');
                } elseif (SupervisoryRule::needsDocument($grade) && ! $this->hasFile('supervisory_document')) {
                    $validator->errors()->add('supervisory_document', 'Please attach a document showing that staff report to you.');
                }
            }

            // Reject anything that survived folding and still cannot be stored,
            // rather than letting the database reject the whole request.
            foreach ($this->all() as $field => $value) {
                if (is_string($value) && ! self::isLatin1Representable($value)) {
                    $validator->errors()->add(
                        $field,
                        'This field contains a character that cannot be stored. Please use plain text.',
                    );
                }
            }
        });
    }

    /** The first and last name must be in it; case, accents, spaces and a middle name do not matter. */
    private function isOwnName(string $attribute, string $value, Closure $fail): void
    {
        $letters = fn (string $name): string => (string) preg_replace('/[^a-z]/', '', Str::lower(Str::ascii($name)));

        foreach (['fname', 'lname'] as $field) {
            if (! str_contains($letters($value), $letters((string) $this->input($field)))) {
                $fail('Please type your full name as it appears in your details: ' . $this->input('fname') . ' ' . $this->input('lname') . '.');

                return;
            }
        }
    }

    /** Staff adding someone by hand decide for themselves. */
    protected function supervisoryRuleApplies(): bool
    {
        return SupervisoryRule::isOn()
            && app(SupervisoryService::class)->covers(Training::query()->find($this->integer('training_id')));
    }

    protected function gradeRequired(): bool
    {
        return true;
    }

    /**
     * The dropdown choices, for the forms that post here.
     *
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            'genders'             => self::GENDERS,
            'civil_statuses'      => self::CIVIL_STATUSES,
            'sectors'             => self::SECTORS,
            'position_levels'     => self::POSITION_LEVELS,
            'employment_statuses' => self::EMPLOYMENT_STATUSES,
            'locations'           => self::LOCATIONS,
        ];
    }

    public function messages(): array
    {
        return [
            'birthdate.required'        => 'Please enter your date of birth.',
            'birthdate.date_format'     => 'Please enter a valid date of birth.',
            'birthdate.before_or_equal' => 'You must be at least 18 years old.',
            'birthdate.after'           => 'Please check the year of your date of birth.',
            'mobileno.regex'       => 'Enter an 11-digit mobile number beginning 09.',
            'radioPersonal.*'     => 'Consent to the use of your personal data is required to register.',
            'radioCharge.*'       => 'Agreement to the payment terms is required to register.',
            'radioCert.*'         => 'Agreement to the certificate terms is required to register.',
            'signature.required'  => 'Please type your full name to sign.',
            'training_id.exists'   => 'That training is not open for registration.',
            'training_id.required' => 'Choose a training to register for.',
        ];
    }

    /**
     * Fold the typographic characters that routinely arrive from word
     * processors and phone keyboards into their ASCII equivalents.
     */
    public static function foldToLatin1(string $value): string
    {
        return strtr($value, [
            "\u{2018}" => "'",  "\u{2019}" => "'",  "\u{201A}" => "'",
            "\u{201C}" => '"',  "\u{201D}" => '"',  "\u{201E}" => '"',
            "\u{2013}" => '-',  "\u{2014}" => '-',  "\u{2212}" => '-',
            "\u{2026}" => '...', "\u{00A0}" => ' ', "\u{2022}" => '-',
            "\u{02BC}" => "'",  "\u{2032}" => "'",  "\u{2033}" => '"',
        ]);
    }

    /** Whether every character can be stored in a latin1 column. */
    public static function isLatin1Representable(string $value): bool
    {
        $converted = @iconv('UTF-8', 'ISO-8859-1', $value);

        return $converted !== false;
    }
}
