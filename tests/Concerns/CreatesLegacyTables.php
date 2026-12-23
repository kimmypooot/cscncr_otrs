<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy tables, which Laravel does not migrate.
 *
 * `trainings` and `participants` predate this application and are shared with
 * the legacy PHP site, so there is no migration to run for them — the real
 * schema is whatever production already has. These definitions mirror it
 * closely enough to exercise the code paths that touch them, including the
 * NOT NULL columns that have no DEFAULT (the strict-mode trap: the legacy
 * INSERT silently receives an implicit '', while the same INSERT from Laravel,
 * which sets strict mode on its session, fails outright).
 *
 * SchemaConformanceTest is what checks these definitions against the real
 * MySQL schema; it runs only when pointed at MySQL explicitly.
 */
trait CreatesLegacyTables
{
    protected function createTrainingsTable(): void
    {
        Schema::create('trainings', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 254);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('link', 254)->nullable();
            $table->date('deadline')->nullable();
            $table->string('location', 254)->nullable();
            $table->string('fee', 12)->nullable();
            $table->string('mode', 16)->nullable();
            $table->string('special_event', 12)->nullable();
            $table->string('status_trng', 254)->nullable();
            $table->text('target')->nullable();
            $table->string('level', 64)->nullable();
            $table->integer('slots')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 24)->nullable();
        });
    }

    protected function createParticipantsTable(): void
    {
        // Mirrors the legacy participants table closely enough to exercise the
        // write path, including the NOT NULL columns that have no default.
        Schema::create('participants', function (Blueprint $table) {
            $table->increments('id');
            foreach ([
                'fname' => 64, 'mname' => 64, 'lname' => 64, 'email' => 64,
                'pwd' => 12, 'civilstatus' => 16, 'mobileno' => 16,
                'salary_grade' => 12, 'positiontitle' => 254, 'position_level' => 64,
                'employment_status' => 64, 'agency_unit' => 254, 'agency_name' => 254,
                'sector' => 64, 'location' => 254, 'food_restrictions' => 254,
                'agency_address' => 254, 'home_address' => 254,
                'radioPersonal' => 3, 'radioCharge' => 3, 'radioCert' => 3,
                'civil_servant' => 12, 'training' => 254, 'date_training' => 128,
                'status_training' => 24, 'status' => 24, 'orno' => 12, 'ordate' => 12,
                'collecting_officer' => 64, 'remarks' => 254, 'proof_file' => 1024,
                'day1_status' => 36, 'day2_status' => 36, 'day3_status' => 36,
                'day4_status' => 36, 'day5_status' => 36, 'day1_file' => 1024,
                'day2_file' => 1024, 'day3_file' => 1024, 'day4_file' => 1024,
                'day5_file' => 1024, 'cert_file' => 1024, 'timereg' => 36,
            ] as $column => $length) {
                $table->string($column, $length);
            }
            $table->string('gender', 255)->nullable();
            $table->integer('age');
            $table->date('training_start_date')->nullable();
            $table->date('training_end_date')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
        });
    }
}
