<?php

namespace Tests\Concerns;

use App\Models\StaffUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Builds the legacy `users_cscncr` table and staff accounts for tests.
 *
 * Tests authenticate as a StaffUser rather than the starter kit's User, because
 * that is the model the application actually authenticates — and because
 * privileged actions record `$request->user()->email` in the audit log, so the
 * actor written during a test should be the same kind of actor written in
 * production.
 */
trait CreatesStaffUsers
{
    protected function createStaffTable(): void
    {
        if (Schema::hasTable('users_cscncr')) {
            return;
        }

        Schema::create('users_cscncr', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 124);
            $table->string('username', 64);
            $table->string('password', 512);
            $table->dateTime('password_changed_at')->nullable();
            $table->string('email', 128);
            $table->string('fo_rsu', 128);
            $table->string('type', 12);
            $table->string('role', 36);
        });
    }

    /**
     * The single staff-account factory.
     *
     * Defaults to the HRD administrator, since that is the account most tests
     * need; pass overrides for anything else.
     */
    protected function makeStaff(array $overrides = []): StaffUser
    {
        $this->createStaffTable();

        return StaffUser::forceCreate(array_merge([
            'name'     => 'CSC NCR - Human Resource Division',
            'username' => 'cscncr.hrd',
            'password' => Hash::make('a-sufficiently-long-password'),
            'email'    => 'ncr.hrd@csc.gov.ph',
            'fo_rsu'   => 'hrd',
            'type'     => 'hrd',
            'role'     => 'admin',
        ], $overrides));
    }

    /** An HRD administrator — the only role that reaches the Document module. */
    protected function hrdAdmin(array $overrides = []): StaffUser
    {
        return $this->makeStaff($overrides);
    }

    /**
     * A field-office account: can sign in, sees only its own office.
     *
     * 24 of the 25 production accounts look like this.
     */
    protected function fieldOffice(string $office = 'DOH', array $overrides = []): StaffUser
    {
        return $this->makeStaff(array_merge([
            'name'     => 'CSC FO - ' . $office,
            'username' => strtolower($office),
            'email'    => strtolower($office) . '@csc.gov.ph',
            'fo_rsu'   => strtolower($office),
            'type'     => $office,
            'role'     => 'user',
        ], $overrides));
    }

}
