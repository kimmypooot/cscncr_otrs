<?php

namespace Tests\Feature;

use App\Http\Requests\RegisterParticipantRequest;
use App\Http\Requests\StoreCollectingOfficerRequest;
use App\Models\CollectingOfficer;
use App\Models\Training;
use App\Services\RegistrationService;
use App\Services\TrainingService;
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
        $training = new Training;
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

        return $method->invoke(new RegistrationService, $input, $training, 'X', '2026-01-01', '2026-01-02');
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

        foreach ((new RegisterParticipantRequest)->rules() as $field => $ruleSet) {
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

    // ------------------------------------------------- collecting_officer

    /**
     * The collecting-officer write path against the real schema.
     *
     * Same two hazards, same table-shaped check: all three varchars are
     * NOT NULL with no DEFAULT, so every one has to be named, and each is
     * varchar(64), so each validated field needs a bound no wider than that.
     */
    public function test_the_collecting_officer_insert_supplies_every_required_column(): void
    {
        $written = CollectingOfficer::WRITABLE;
        $missing = [];

        foreach ($this->columns('collecting_officer') as $name => $column) {
            $mustSupply = $column->IS_NULLABLE === 'NO'
                && $column->COLUMN_DEFAULT === null
                && ! str_contains((string) $column->EXTRA, 'auto_increment');

            if ($mustSupply && ! in_array($name, $written, true)) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'Strict mode rejects an insert that omits these columns');
        $this->assertSame(
            [],
            array_values(array_diff($written, array_keys($this->columns('collecting_officer')))),
            'These columns do not exist on collecting_officer',
        );
    }

    public function test_every_collecting_officer_field_fits_its_column(): void
    {
        $columns = $this->columns('collecting_officer');
        $tooWide = [];

        foreach ((new StoreCollectingOfficerRequest)->rules() as $field => $ruleSet) {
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

    // ---------------------------------------------------------- trainings

    /**
     * The row TrainingService writes, at its widest.
     *
     * Values are the longest each validation rule admits, so a varchar that
     * fits here fits anything the form can produce. `fee` and `special_event`
     * are the two that are not simply "the max: rule": the request validates
     * `fee` as an integer and the service stores it grouped ("9,999,999"), and
     * `special_event` is a checkbox stored as the legacy flag 'Yes'.
     *
     * @return array<string,mixed>
     */
    private function widestTrainingRow(): array
    {
        $method = new ReflectionMethod(TrainingService::class, 'row');
        $method->setAccessible(true);

        $longest = fn (array $values) => array_reduce(
            $values,
            fn (string $carry, string $value) => strlen($value) > strlen($carry) ? $value : $carry,
            '',
        );

        return $method->invoke(new TrainingService, [
            'name'          => str_repeat('N', 254),
            'location'      => str_repeat('L', 254),
            'start_date'    => '2026-01-01',
            'end_date'      => '2026-01-02',
            'deadline'      => '2025-12-01',
            'mode'          => $longest(Training::ENTRY_MODES),
            'link'          => 'https://' . str_repeat('k', 246),
            'fee'           => number_format(9999999),
            'level'         => $longest(Training::LEVELS),
            'slots'         => 9999,
            'status_trng'   => $longest(Training::CYCLES),
            'special_event' => 'Yes',
            'pillar'        => $longest(Training::PILLARS),
            'allow_late_registration' => true,
            'target'        => str_repeat('T', 2000),
            'description'   => str_repeat('D', 5000),
        ], true);
    }

    /**
     * Ten columns on `trainings` are NOT NULL with no DEFAULT — including
     * `link`, which holds '.' when there is no online link and is therefore
     * the one most likely to be dropped from an INSERT by someone tidying up.
     */
    public function test_the_training_insert_supplies_every_required_column(): void
    {
        $written = array_keys($this->widestTrainingRow());
        $missing = [];

        foreach ($this->columns('trainings') as $name => $column) {
            $mustSupply = $column->IS_NULLABLE === 'NO'
                && $column->COLUMN_DEFAULT === null
                && ! str_contains((string) $column->EXTRA, 'auto_increment');

            if ($mustSupply && ! in_array($name, $written, true)) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'Strict mode rejects an insert that omits these columns');
        $this->assertSame(
            [],
            array_values(array_diff($written, array_keys($this->columns('trainings')))),
            'These columns do not exist on trainings',
        );
    }

    public function test_the_widest_training_row_fits_its_columns(): void
    {
        $columns = $this->columns('trainings');
        $overflow = [];

        foreach ($this->widestTrainingRow() as $field => $value) {
            $column = $columns[$field] ?? null;

            if ($column === null || $column->DATA_TYPE !== 'varchar' || ! is_string($value)) {
                continue;
            }

            if (strlen($value) > (int) $column->LEN) {
                $overflow[$field] = strlen($value) . ' chars into varchar(' . (int) $column->LEN . ')';
            }
        }

        $this->assertSame([], $overflow, 'These values can exceed their column under strict mode');
    }
}
