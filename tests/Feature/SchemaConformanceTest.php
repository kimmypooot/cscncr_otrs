<?php

namespace Tests\Feature;

use App\Http\Requests\RegisterParticipantRequest;
use App\Models\Training;
use App\Services\RegistrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\In;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Conformance of the registration INSERT against the REAL MySQL schema.
 *
 * The rest of the suite runs on in-memory SQLite, which cannot see the two
 * things most likely to break a write against this database:
 *
 *   - NOT NULL columns with no DEFAULT. Laravel runs strict sql_mode where the
 *     server's global mode does not, so omitting one fails the insert outright.
 *   - varchar widths. Under strict mode an over-long value errors rather than
 *     being truncated, so every validated field needs an effective length bound
 *     no wider than its column.
 *
 * DELIBERATELY SKIPPED unless the connection really is MySQL, and it carries no
 * RefreshDatabase trait — it only reads information_schema and the application's
 * own code, and must never be given a database it would migrate. To run it:
 *
 *     DB_CONNECTION=mysql php vendor/bin/phpunit --filter=SchemaConformanceTest
 *
 * Extend this when porting the next legacy write path rather than rediscovering
 * the same two hazards.
 */
class SchemaConformanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Runs only against the real MySQL schema.');
        }
    }

    /** @return array<string,mixed> The row RegistrationService would insert. */
    private function writtenRow(): array
    {
        $training = new Training();
        $training->forceFill(['id' => 1, 'name' => 'X', 'slots' => 1]);

        $input = [];
        foreach ([
            'fname', 'mname', 'lname', 'email', 'gender', 'pwd', 'civilstatus',
            'mobileno', 'salary_grade', 'positiontitle', 'position_level',
            'employment_status', 'agency_unit', 'agency_name', 'sector',
            'location', 'civil_servant', 'food_restrictions', 'agency_address',
            'home_address', 'radioPersonal', 'radioCharge', 'radioCert',
        ] as $field) {
            $input[$field] = 'X';
        }
        $input['age'] = 30;

        $method = new ReflectionMethod(RegistrationService::class, 'row');
        $method->setAccessible(true);

        return $method->invoke(new RegistrationService(), $input, $training, 'X', '2026-01-01', '2026-01-02');
    }

    /** @return array<string,object> */
    private function columns(string $table): array
    {
        $out = [];

        foreach (DB::select('
            SELECT COLUMN_NAME, IS_NULLABLE, COLUMN_DEFAULT, DATA_TYPE,
                   CHARACTER_MAXIMUM_LENGTH AS LEN, EXTRA
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
        ', [$table]) as $column) {
            $out[$column->COLUMN_NAME] = $column;
        }

        return $out;
    }

    public function test_every_column_requiring_a_value_is_written(): void
    {
        $written = array_keys($this->writtenRow());
        $missing = [];

        foreach ($this->columns('participants') as $name => $column) {
            $mustSupply = $column->IS_NULLABLE === 'NO'
                && $column->COLUMN_DEFAULT === null
                && ! str_contains((string) $column->EXTRA, 'auto_increment');

            if ($mustSupply && ! in_array($name, $written, true)) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'Strict mode rejects an insert that omits these columns');
    }

    public function test_no_column_is_written_that_does_not_exist(): void
    {
        $this->assertSame(
            [],
            array_values(array_diff(array_keys($this->writtenRow()), array_keys($this->columns('participants')))),
        );
    }

    public function test_every_validated_text_field_fits_its_column(): void
    {
        $columns = $this->columns('participants');
        $tooWide = [];

        foreach ((new RegisterParticipantRequest())->rules() as $field => $ruleSet) {
            $column = $columns[$field] ?? null;

            if ($column === null || $column->DATA_TYPE !== 'varchar') {
                continue;
            }

            $bound = $this->effectiveBound((array) $ruleSet);

            if ($bound === null || $bound > (int) $column->LEN) {
                $tooWide[$field] = sprintf(
                    'bound %s vs varchar(%d)',
                    $bound ?? 'unbounded',
                    (int) $column->LEN,
                );
            }
        }

        $this->assertSame([], $tooWide, 'These fields can exceed their column under strict mode');
    }

    public function test_values_the_service_sets_itself_fit_their_columns(): void
    {
        $columns = $this->columns('participants');
        $overflow = [];

        foreach ($this->writtenRow() as $field => $value) {
            $column = $columns[$field] ?? null;

            if ($column === null || $column->DATA_TYPE !== 'varchar' || ! is_string($value)) {
                continue;
            }

            if (strlen($value) > (int) $column->LEN) {
                $overflow[$field] = strlen($value) . ' chars into varchar(' . (int) $column->LEN . ')';
            }
        }

        $this->assertSame([], $overflow);
    }

    /**
     * The longest value a rule set can admit.
     *
     * A closed vocabulary bounds length more tightly than any max: rule, so a
     * field validated with Rule::in needs no max: of its own.
     */
    private function effectiveBound(array $ruleSet): ?int
    {
        $bound = null;

        foreach ($ruleSet as $rule) {
            if (is_string($rule) && str_starts_with($rule, 'max:')) {
                $bound = min($bound ?? PHP_INT_MAX, (int) substr($rule, 4));
                continue;
            }

            if ($rule instanceof In) {
                preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', substr((string) $rule, 3), $matches);
                $longest = 0;

                foreach ($matches[1] as $member) {
                    $longest = max($longest, strlen(str_replace('\\"', '"', $member)));
                }

                if ($longest > 0) {
                    $bound = min($bound ?? PHP_INT_MAX, $longest);
                }

                continue;
            }

            // A fixed-length numeric pattern, e.g. the 09XXXXXXXXX mobile rule.
            if (is_string($rule) && preg_match('/^regex:.*\\\\d\\{(\\d+)\\}/', $rule, $matches)) {
                $bound = min($bound ?? PHP_INT_MAX, 2 + (int) $matches[1]);
            }
        }

        return $bound;
    }
}
