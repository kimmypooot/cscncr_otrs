<?php

namespace Tests\Concerns;

use App\Models\Participant;
use App\Models\Training;

/** A training and people registered for it, on whatever dates the test needs. */
trait MakesRegistrations
{
    /** @param  array<string, mixed>  $overrides */
    protected function training(array $overrides = []): Training
    {
        return Training::forceCreate($overrides + [
            'name'        => 'Records Management Course',
            'start_date'  => '2026-03-02',
            'end_date'    => '2026-03-04',
            'deadline'    => '2026-02-20',
            'location'    => 'CSC NCR',
            'fee'         => '1,000',
            'mode'        => 'Face to Face',
            'status_trng' => Training::CYCLE_ACCEPTING_PAYMENTS,
            'level'       => 'Technical',
            'slots'       => 5,
            'status'      => 'Active',
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    protected function register(Training $training, array $overrides = []): Participant
    {
        static $n = 0;
        $n++;

        $blank = array_fill_keys([
            'fname', 'mname', 'lname', 'email', 'pwd', 'civilstatus', 'mobileno', 'salary_grade', 'positiontitle',
            'position_level', 'employment_status', 'agency_unit', 'agency_name', 'sector', 'location',
            'food_restrictions', 'agency_address', 'home_address', 'radioPersonal', 'radioCharge', 'radioCert',
            'civil_servant', 'orno', 'ordate', 'collecting_officer', 'remarks', 'proof_file', 'day1_status',
            'day2_status', 'day3_status', 'day4_status', 'day5_status', 'day1_file', 'day2_file', 'day3_file',
            'day4_file', 'day5_file', 'cert_file', 'timereg',
        ], '');

        return Participant::forceCreate($overrides + [
            'fname'               => 'JUAN',
            'lname'               => 'SANTOS',
            'email'               => "person{$n}@example.ph",
            'age'                 => 34,
            'location'            => 'DOH',
            'training'            => $training->name,
            'date_training'       => $training->dateRange(),
            'training_start_date' => $training->start_date?->toDateString(),
            'training_end_date'   => $training->end_date?->toDateString(),
            'status'              => Participant::STATUS_PAID,
            'status_training'     => Participant::TRAINING_NOT_COMPLETED,
        ] + $blank);
    }
}
