<?php

namespace Tests\Feature;

use App\Services\DatabaseRestoreService;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

/**
 * What must be refused. The restore itself needs MySQL: run
 * `php artisan otrs:restore <name> --database=<empty database>` after changing it.
 */
class RestoreTest extends TestCase
{
    use RefreshDatabase;

    private const DUMP = "-- OTRS database backup\n-- Generated: 2026-12-01 08:00:00 UTC\n\n"
        . "DROP TABLE IF EXISTS `t`;\nCREATE TABLE `t` (\n  `a` text\n);\n\nINSERT INTO `t` (`a`) VALUES ('x;\\ny');\nINSERT INTO `t` (`a`) VALUES (NULL);\n\n"
        . "SET FOREIGN_KEY_CHECKS=1;\n-- End of backup\n";

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/restore_' . getmypid());
        config(['otrs.secure_storage.root' => $this->root]);
        File::put(SecureStorage::writeTargetForBackup('good.sql'), self::DUMP);
        File::put(SecureStorage::writeTargetForBackup('cut.sql'), substr(self::DUMP, 0, -30));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_it_reads_what_a_backup_holds(): void
    {
        $this->assertSame(
            ['taken' => '2026-12-01 08:00:00 UTC', 'tables' => ['t'], 'rows' => 2],
            app(DatabaseRestoreService::class)->inspect(SecureStorage::resolveBackupPath('db_backup/good.sql')),
        );
    }

    public function test_a_cut_off_backup_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        app(DatabaseRestoreService::class)->restore(SecureStorage::resolveBackupPath('db_backup/cut.sql'), DB::connection());
    }

    public function test_a_missing_file_a_wrong_name_and_the_live_name_are_refused(): void
    {
        $live = DB::connection()->getDatabaseName();

        $this->artisan('otrs:restore', ['file' => '../../.env'])->assertFailed();
        $this->artisan('otrs:restore', ['file' => 'cut.sql'])->assertFailed();
        $this->artisan('otrs:restore', ['file' => 'good.sql', '--database' => strtoupper($live)])->assertFailed();
        $this->artisan('otrs:restore', ['file' => 'good.sql'])
            ->expectsQuestion('Type the name of the database to continue', 'something else')
            ->expectsOutputToContain('Nothing was changed')
            ->assertFailed();
    }
}
