<?php

namespace Tests\Feature;

use App\Services\AuditLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * The application-wide audit trail.
 *
 * Three properties matter more than the rest, and each has cost someone an
 * incident somewhere: it must never log a credential, it must never break the
 * action it is recording, and it must survive the caller's rollback.
 */
class AuditLogTest extends TestCase
{
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The legacy table, which Laravel does not migrate.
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

    private function lastEntry(): object
    {
        return DB::table('audit_log')->latest('id')->first();
    }

    // ------------------------------------------------------------- recording

    public function test_an_action_is_recorded(): void
    {
        AuditLog::record('PAYMENT_STATUS_CHANGED', 'participant', 42, detail: 'Marked paid');

        $entry = $this->lastEntry();
        $this->assertSame('PAYMENT_STATUS_CHANGED', $entry->action);
        $this->assertSame('participant', $entry->entity_type);
        $this->assertSame('42', $entry->entity_id);
        $this->assertSame('Marked paid', $entry->detail);
    }

    public function test_before_and_after_are_stored_as_json(): void
    {
        AuditLog::record('X', 'participant', 1, before: ['status' => 'Pending'], after: ['status' => 'Paid']);

        $entry = $this->lastEntry();
        $this->assertSame(['status' => 'Pending'], json_decode($entry->before_json, true));
        $this->assertSame(['status' => 'Paid'], json_decode($entry->after_json, true));
    }

    public function test_an_anonymous_actor_is_recorded_as_such(): void
    {
        AuditLog::record('LOGIN_FAILED');

        $this->assertSame('anonymous', $this->lastEntry()->actor);
    }

    public function test_the_signed_in_user_becomes_the_actor_with_their_role(): void
    {
        $this->actingAs($this->hrdAdmin());

        // A request must exist for the actor to be derived from it.
        $this->get('/');

        AuditLog::record('BACKUP_CREATED', 'backup', 'dump.sql');

        $entry = $this->lastEntry();
        $this->assertSame('cscncr.hrd', $entry->actor);
        $this->assertSame('admin/hrd', $entry->actor_role);
    }

    public function test_an_explicit_actor_overrides_the_session(): void
    {
        AuditLog::record('X', actor: 'someone.else');

        $this->assertSame('someone.else', $this->lastEntry()->actor);
    }

    // -------------------------------------------------------------- redaction

    public function test_credentials_are_never_written(): void
    {
        AuditLog::record('USER_UPDATED', 'user', 1, after: [
            'username' => 'doh',
            'password' => 'hunter2',
            'password_hash' => '$2y$10$abcdefghijklmnopqrstuv',
            'token' => 'deadbeef',
            'csrf_token' => 'abc123',
        ]);

        $after = $this->lastEntry()->after_json;

        foreach (['hunter2', '$2y$10$abcdefghijklmnopqrstuv', 'deadbeef', 'abc123'] as $secret) {
            $this->assertStringNotContainsString($secret, $after);
        }

        $decoded = json_decode($after, true);
        $this->assertSame('doh', $decoded['username'], 'non-secret fields survive');
        $this->assertSame('[redacted]', $decoded['password']);
        $this->assertSame('[redacted]', $decoded['token']);
    }

    public function test_redaction_reaches_nested_values(): void
    {
        AuditLog::record('X', after: ['outer' => ['inner' => ['password' => 'hunter2']]]);

        $this->assertStringNotContainsString('hunter2', $this->lastEntry()->after_json);
    }

    public function test_redaction_ignores_key_case(): void
    {
        AuditLog::record('X', after: ['PASSWORD' => 'hunter2', 'Token' => 'deadbeef']);

        $after = $this->lastEntry()->after_json;
        $this->assertStringNotContainsString('hunter2', $after);
        $this->assertStringNotContainsString('deadbeef', $after);
    }

    // ----------------------------------------------------------- recordChange

    public function test_only_changed_fields_are_recorded(): void
    {
        AuditLog::recordChange('PARTICIPANT_UPDATED', 'participant', 7,
            ['fname' => 'JUAN', 'lname' => 'SANTOS', 'status' => 'Pending'],
            ['fname' => 'JUAN', 'lname' => 'SANTOS', 'status' => 'Paid'],
        );

        $entry = $this->lastEntry();
        $this->assertSame(['status' => 'Pending'], json_decode($entry->before_json, true));
        $this->assertSame(['status' => 'Paid'], json_decode($entry->after_json, true));
        $this->assertSame('Changed: status', $entry->detail);
    }

    public function test_no_entry_is_created_when_nothing_changed(): void
    {
        AuditLog::recordChange('X', 'participant', 7, ['a' => 1], ['a' => 1]);

        $this->assertSame(0, DB::table('audit_log')->count());
    }

    public function test_a_type_only_difference_is_not_a_change(): void
    {
        // Values arrive as strings from both the database and request input,
        // so 5 and "5" must not create noise.
        AuditLog::recordChange('X', 'participant', 7, ['slots' => 5], ['slots' => '5']);

        $this->assertSame(0, DB::table('audit_log')->count());
    }

    // ------------------------------------------------------------- fail-open

    public function test_a_missing_table_does_not_break_the_caller(): void
    {
        // Audit logging must never be the reason a privileged action fails.
        Schema::drop('audit_log');

        AuditLog::record('X', 'participant', 1);

        $this->assertTrue(true, 'record() returned without throwing');
    }

    public function test_an_oversized_snapshot_is_truncated_rather_than_rejected(): void
    {
        AuditLog::record('X', 'participant', 1, after: ['blob' => str_repeat('a', 80000)]);

        $after = $this->lastEntry()->after_json;
        $this->assertLessThan(70000, strlen($after));
        $this->assertStringContainsString('[truncated]', $after);
    }

    public function test_long_values_are_trimmed_to_their_columns(): void
    {
        AuditLog::record(str_repeat('A', 100), str_repeat('B', 100), str_repeat('C', 100),
            detail: str_repeat('D', 900));

        $entry = $this->lastEntry();
        $this->assertSame(40, strlen($entry->action));
        $this->assertSame(40, strlen($entry->entity_type));
        $this->assertSame(64, strlen($entry->entity_id));
        $this->assertSame(500, strlen($entry->detail));
    }
}
