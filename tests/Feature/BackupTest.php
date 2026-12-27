<?php

namespace Tests\Feature;

use App\Services\DatabaseBackupService;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Database backups.
 *
 * These cover access, path safety and the UI contract. They deliberately do
 * NOT prove the dump restores — that needs real MySQL and a real restore, which
 * is what `php scripts/verify-restore.php` does. **A change to the backup code
 * is not verified until that script has been run.** Reading a dump and
 * believing it is exactly how the previous unrestorable 30 MB file happened.
 */
class BackupTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        // Never the real tree: it holds the live dumps.
        $this->root = storage_path('framework/testing/backups_' . getmypid());
        config(['otrs.secure_storage.root' => $this->root]);

        $this->assertStringNotContainsString(
            'domains/cscncrotrs.com/secure_storage',
            SecureStorage::backupsBaseDir(),
            'tests must never resolve to the real backup directory',
        );

        RateLimiter::clear('backup:cscncr.hrd');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    private function seedBackup(string $name, string $contents = "-- dump\n"): string
    {
        $path = SecureStorage::writeTargetForBackup($name);
        File::put($path, $contents);

        return $path;
    }

    // ------------------------------------------------------------- access

    public function test_a_field_office_cannot_reach_backups(): void
    {
        // A dump holds every participant row and every bcrypt hash.
        $fieldOffice = $this->fieldOffice('DOH');

        $this->actingAs($fieldOffice)->get('/admin/backups')->assertForbidden();
        $this->actingAs($fieldOffice)->post('/admin/backups')->assertForbidden();
        $this->actingAs($fieldOffice)->get('/admin/backups/anything.sql')->assertForbidden();
    }

    public function test_an_anonymous_visitor_cannot_reach_backups(): void
    {
        $this->get('/admin/backups')->assertRedirect('/login');
    }

    public function test_hrd_sees_the_backup_list(): void
    {
        $this->seedBackup('OTRS-backup_db-01-01-2026_120000.sql');

        $this->actingAs($this->hrdAdmin())
            ->get('/admin/backups')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('backups/Index')
                ->has('backups', 1)
                ->where('retention', DatabaseBackupService::RETENTION));
    }

    // -------------------------------------------------------- path safety

    public function test_the_download_path_cannot_escape_the_backup_directory(): void
    {
        // The retired send_email-bkup.php built its path as
        // "db_backup/" . $_POST['file'] with no basename(), so "../../.env"
        // exfiltrated the database credentials and all four Gmail passwords.
        $hrd = $this->hrdAdmin();

        foreach ([
            '../../.env',
            '..%2F..%2F.env',
            '/etc/passwd',
            'subdir/../../../.env',
        ] as $attempt) {
            $response = $this->actingAs($hrd)->get('/admin/backups/' . $attempt);

            $this->assertContains(
                $response->getStatusCode(),
                [403, 404],
                'traversal attempt was not refused: ' . $attempt,
            );
        }
    }

    public function test_only_sql_filenames_are_routable(): void
    {
        $this->actingAs($this->hrdAdmin())->get('/admin/backups/dump.php')->assertNotFound();
        $this->actingAs($this->hrdAdmin())->get('/admin/backups/.env')->assertNotFound();
    }

    public function test_a_missing_backup_is_a_404_not_an_error(): void
    {
        $this->actingAs($this->hrdAdmin())
            ->get('/admin/backups/OTRS-backup_db-01-01-1999_000000.sql')
            ->assertNotFound();
    }

    public function test_an_existing_backup_downloads(): void
    {
        $this->seedBackup('OTRS-backup_db-01-01-2026_120000.sql', "-- OTRS database backup\n");

        $this->actingAs($this->hrdAdmin())
            ->get('/admin/backups/OTRS-backup_db-01-01-2026_120000.sql')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/sql')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    // ---------------------------------------------------------- behaviour

    public function test_the_backup_directory_is_not_world_readable(): void
    {
        $mode = substr(sprintf('%o', fileperms(SecureStorage::backupsBaseDir())), -3);

        $this->assertSame('700', $mode);
    }

    public function test_repeated_backups_are_rate_limited(): void
    {
        // A dump reads every row in the database; running several at once is how
        // a backup becomes an outage.
        $hrd = $this->hrdAdmin();

        for ($i = 0; $i < 3; $i++) {
            RateLimiter::hit('backup:cscncr.hrd', 600);
        }

        $this->actingAs($hrd)->post('/admin/backups')->assertSessionHasErrors('backup');
    }

    public function test_rate_limiting_is_keyed_per_actor_not_globally(): void
    {
        // Keying on IP alone meant every member of staff behind the office NAT
        // shared one bucket, and ordinary use 429'd the whole office.
        for ($i = 0; $i < 3; $i++) {
            RateLimiter::hit('backup:cscncr.hrd', 600);
        }

        $this->assertTrue(RateLimiter::tooManyAttempts('backup:cscncr.hrd', 3));
        $this->assertFalse(RateLimiter::tooManyAttempts('backup:someone.else', 3));
    }

    public function test_rate_limit_counters_are_excluded_from_the_dump(): void
    {
        // Restoring yesterday's rate-limit counters is pointless, and they are
        // the one table guaranteed to be stale by the time anyone restores.
        $this->assertContains('rate_limits', DatabaseBackupService::EXCLUDED_TABLES);
    }

    public function test_sizes_are_reported_in_units_a_person_reads(): void
    {
        $service = new DatabaseBackupService;

        $this->assertSame('512 B', $service->humanBytes(512));
        $this->assertSame('2 KB', $service->humanBytes(2048));
        $this->assertSame('1.5 MB', $service->humanBytes(1572864));
    }

    public function test_retention_keeps_ten(): void
    {
        $this->assertSame(10, DatabaseBackupService::RETENTION);
    }

    public function test_listing_is_newest_first(): void
    {
        $old = $this->seedBackup('OTRS-backup_db-01-01-2026_010000.sql');
        $new = $this->seedBackup('OTRS-backup_db-02-01-2026_010000.sql');
        touch($old, time() - 7200);
        touch($new, time());

        $names = array_column((new DatabaseBackupService)->list(), 'name');

        $this->assertSame('OTRS-backup_db-02-01-2026_010000.sql', $names[0]);
    }

    public function test_the_dump_is_never_attached_to_an_email(): void
    {
        // One file contains every participant PII row plus every bcrypt hash.
        // It used to be emailed, which put all of it into a third-party mailbox
        // in cleartext — and at 30 MB+ the send failed anyway, so a perfectly
        // good backup was reported as broken.
        $source = file_get_contents(app_path('Services/DatabaseBackupService.php'))
            . file_get_contents(app_path('Http/Controllers/BackupController.php'));

        foreach (['attach(', 'attachFromStorage', 'attachData'] as $forbidden) {
            $this->assertStringNotContainsString(
                $forbidden,
                $source,
                'the dump must never be attached to anything',
            );
        }
    }
}
