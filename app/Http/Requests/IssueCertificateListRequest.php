<?php

namespace App\Http\Requests;

use App\Models\Training;
use App\Rules\PrintableOnCertificate;
use App\Support\CertificatePdf;
use Closure;
use Illuminate\Validation\Rule;

/** One certificate format for a pasted list: a name, position and agency on each line. */
class IssueCertificateListRequest extends IssueCertificateRequest
{
    public const MAX_NAMES = 200;

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'training_name' => ['required', 'string', 'max:254', new PrintableOnCertificate],
            'starts_on'     => ['required', 'date_format:Y-m-d'],
            'ends_on'       => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'mode'          => ['required', Rule::in(Training::ENTRY_MODES)],
            'people'        => ['bail', 'required', 'string', function (string $attribute, string $value, Closure $fail): void {
                $people = $this->people();

                if ($people === [] || count($people) > self::MAX_NAMES) {
                    $fail($people === [] ? 'Paste at least one name.' : 'Paste up to ' . self::MAX_NAMES . ' names at a time. This list has ' . count($people) . '.');

                    return;
                }

                foreach ($people as $line => $person) {
                    $problem = match (true) {
                        count($person) > 3                                     => 'has more than a name, position and agency.',
                        $person[0] === ''                                      => 'has no name.',
                        max(array_map(mb_strlen(...), $person)) > 254          => 'is too long.',
                        ! CertificatePdf::canPrint(mb_strtoupper($person[0]) . implode('', $person)) => 'has a character that cannot be printed on a certificate.',
                        default                                                => null,
                    };

                    if ($problem !== null) {
                        $fail("Line {$line} {$problem}");

                        return;
                    }
                }
            }],
        ];
    }

    /** @return array<int, list<string>> The cells of each line that is not blank, by line number. */
    public function people(): array
    {
        $people = [];

        foreach (preg_split('/\r\n|\r|\n/', (string) $this->input('people')) ?: [] as $index => $line) {
            if (trim($line) !== '') {
                $people[$index + 1] = array_map(trim(...), preg_split('/[\t|]/', rtrim($line)) ?: []);
            }
        }

        return $people;
    }
}
