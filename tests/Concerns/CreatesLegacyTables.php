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
            $table->boolean('allow_late_registration')->default(false);
            $table->string('pillar', 64)->default('');
        });
    }

    protected function createParticipantsTable(): void
    {
        Schema::create('participant_profiles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('email', 64)->unique();
            $table->string('password')->nullable();
            $table->text('data');
            $table->timestamps();
        });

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
            $table->string('prime_hrm_discount', 3)->default('No');
        });
    }

    /**
     * `collecting_officer` — the staff who receive training payments.
     *
     * Four columns and nothing else. Verified against production on
     * 2026-12-23: no timestamps, no soft-delete, no `active` flag, no unique
     * index, and all three varchar(64) columns NOT NULL with no DEFAULT (the
     * strict-mode trap, so the write path names every one of them).
     *
     * The column that matters is `name`: `participants.collecting_officer`
     * stores it as text, with no foreign key, so this table and the receipts
     * are kept in step only by CollectingOfficerService's rules.
     */
    protected function createCollectingOfficerTable(): void
    {
        Schema::create('collecting_officer', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 64);
            $table->string('position', 64);
            $table->string('location', 64);
        });
    }

    /**
     * `otrs_list_trainings` — the office's standing list of programme titles.
     *
     * Verified against production on 2026-12-23: three columns, 75 rows, no
     * unique index on `name`, and `type` is NOT NULL with no DEFAULT. It is the
     * source of the legacy create form's "Name of Training" dropdown but is NOT
     * authoritative — 16 of the 90 rows in `trainings` carry a name absent from
     * it — so the ported form offers it as suggestions and still takes free
     * text.
     */
    protected function createTrainingNamesTable(): void
    {
        Schema::create('otrs_list_trainings', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 254);
            $table->string('type', 64);
        });
    }

    /**
     * `hrd_documents` — the outgoing-document control log.
     *
     * Created by the legacy migrations/2026-09-03_hrd_documents.sql and its _v2
     * to _v5 follow-ups, not by a Laravel migration. Mirrors the shape
     * DocumentWriteTest set up inline before this lived here; the columns that
     * matter to the public intake are `status` (every external submission is
     * DRAFT), `submission_method` (ENCODED until the signed file arrives through
     * the upload workflow) and the uniq_series constraint below, which is the
     * backstop behind nextSequenceNumber()'s row lock.
     */
    protected function createHrdDocumentsTable(): void
    {
        Schema::create('hrd_documents', function (Blueprint $table) {
            $table->increments('id');
            $table->string('document_code', 40)->nullable();
            $table->string('token_hash', 64)->nullable();
            $table->string('document_type', 100);
            $table->unsignedSmallInteger('series_year')->nullable();
            $table->unsignedInteger('sequence_no')->nullable();
            $table->string('to_for');
            $table->string('subject');
            $table->date('date_issued');
            $table->string('issuing_office', 150)->default('Civil Service Commission - National Capital Region');
            $table->string('issuing_unit', 150)->default('Human Resource Division');
            $table->string('status', 20)->default('DRAFT');
            $table->string('submission_method', 20)->default('ENCODED');
            $table->text('remarks')->nullable();
            $table->string('revoke_reason')->nullable();
            $table->string('qr_path')->nullable();
            $table->dateTime('qr_generated_at')->nullable();
            $table->string('file_path', 500)->nullable();
            $table->string('file_original_name')->nullable();
            $table->string('file_mime', 100)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->string('updated_by', 64)->nullable();
            $table->string('activated_by', 64)->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->string('archived_by', 64)->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->string('revoked_by', 64)->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->string('restored_by', 64)->nullable();
            $table->dateTime('restored_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->timestamps();

            $table->unique(['document_type', 'series_year', 'sequence_no'], 'uniq_series');
        });
    }

    /** `hrd_document_audit_log` — the module's own audit trail. */
    protected function createHrdDocumentAuditLogTable(): void
    {
        Schema::create('hrd_document_audit_log', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('document_id')->nullable();
            $table->string('action', 30);
            $table->string('actor', 64)->nullable();
            $table->string('detail', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * `password_resets` — the legacy one-time reset tokens, shared with
     * admin/forgot_pw.php and admin/reset_password.php.
     *
     * Mirrors the real schema, including the UNIQUE index on token_hash (which
     * is what makes a token collision an error rather than an ambiguity) and the
     * `created_at` default. `expires_at` is a plain datetime holding a UTC
     * string — see App\Support\PasswordResetTokens for why the expiry
     * comparison happens in PHP rather than with SQL's UTC_TIMESTAMP().
     */
    protected function createPasswordResetsTable(): void
    {
        if (Schema::hasTable('password_resets')) {
            return;
        }

        Schema::create('password_resets', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->char('token_hash', 64)->unique('idx_token_hash');
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->string('requested_ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * `audit_log` — the application-wide audit trail (App\Services\AuditLog).
     *
     * Shared with the legacy app, which is why there is no migration for it.
     */
    protected function createAuditLogTable(): void
    {
        if (Schema::hasTable('audit_log')) {
            return;
        }

        Schema::create('audit_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('action', 40);
            $table->string('entity_type', 40)->nullable();
            $table->string('entity_id', 64)->nullable();
            $table->string('actor', 64)->nullable();
            $table->string('actor_role', 40)->nullable();
            $table->string('detail', 500)->nullable();
            $table->text('before_json')->nullable();
            $table->text('after_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * The exclusive-registration log.
     *
     * Needed by any test that renders the participant roster, because
     * Participant::scopeWithExclusiveFlag() derives the legacy "Registration
     * Type" column from an EXISTS subquery against this table — there is no
     * is_exclusive column.
     */
    protected function createExclusiveRegistrationsTable(): void
    {
        Schema::create('exclusive_registrations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('training', 255)->nullable();
            $table->string('participant_fname', 100)->nullable();
            $table->string('participant_mname', 10)->nullable();
            $table->string('participant_lname', 100)->nullable();
            $table->string('participant_email', 150)->nullable();
            $table->string('agency_name', 150)->nullable();
            $table->string('remarks', 255)->nullable();
            $table->char('token_hash', 64);
            $table->string('status', 20)->default('PENDING');
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('used_at')->nullable();
            $table->integer('participant_id')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->dateTime('revoked_at')->nullable();
            $table->string('revoked_by', 64)->nullable();
            $table->integer('replaced_by_id')->nullable();
        });
    }

    /** `system_settings` — key/value rows shared with the legacy app. */
    protected function createSystemSettingsTable(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->string('setting_key', 64)->primary();
            $table->text('setting_value')->nullable();
            $table->string('updated_by', 64)->nullable();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    /** `hrd_calendar` — entries HRD adds by hand; trainings are not stored here. */
    protected function createHrdCalendarTable(): void
    {
        Schema::create('hrd_calendar', function (Blueprint $table) {
            $table->increments('id');
            $table->string('title');
            $table->dateTime('start');
            $table->dateTime('end');
            $table->string('color', 20)->nullable();
        });
    }
}
