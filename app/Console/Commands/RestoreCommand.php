<?php

namespace App\Console\Commands;

use App\Services\AuditLog;
use App\Services\DatabaseBackupService;
use App\Services\DatabaseRestoreService;
use App\Services\MaintenanceMode;
use App\Services\SecureStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RestoreCommand extends Command
{
    protected $signature = 'otrs:restore
        {file? : Name of a backup, as shown on the Backup page. Leave out to list them}
        {--database= : Practise on this EMPTY database instead of the live one}
        {--skip-backup : Do not back up the live database first (only when it is too damaged to read)}';

    protected $description = 'Put a database backup back. Uploaded files are not part of a backup.';

    public function handle(DatabaseRestoreService $restores, DatabaseBackupService $backups): int
    {
        $file = basename((string) $this->argument('file'));

        if ($file === '') {
            $this->table(['Backup', 'Size', 'Made'], array_map(
                fn (array $b): array => [$b['name'], $backups->humanBytes($b['size']), date('j M Y, g:ia T', $b['modified'])],
                $backups->list(),
            ));

            return self::SUCCESS;
        }

        $path = SecureStorage::resolveBackupPath('db_backup/' . $file);

        if ($path === null) {
            $this->components->error('There is no backup named ' . $file . '. Run this without a name to list them.');

            return self::FAILURE;
        }

        $live = (string) DB::connection()->getDatabaseName();
        $practice = trim((string) $this->option('database'));

        try {
            $dump = $restores->inspect($path);
            $this->components->info(sprintf('%s: made %s, %d tables, %s rows.', $file, $dump['taken'], count($dump['tables']), number_format($dump['rows'])));

            if ($practice !== '') {
                // Names are compared without case: Windows and some servers ignore it.
                if (strcasecmp($practice, $live) === 0) {
                    $this->components->error('That is the live database. To restore it, leave out --database.');

                    return self::FAILURE;
                }

                $target = $restores->connectionTo($practice);

                if ($restores->tablesIn($target) !== []) {
                    $this->components->error("{$practice} is not empty. Practise on an empty database, so nothing in it can be lost.");

                    return self::FAILURE;
                }

                $restores->restore($path, $target);
                $this->components->info("Practice finished: {$practice} now holds this backup. The live database was not touched.");

                return self::SUCCESS;
            }

            $this->components->warn("This replaces EVERYTHING in {$live}, for the old OTRS too. All registrations and payments since {$dump['taken']} will be gone from it.");
            $this->components->warn('This site is closed while it runs. The OLD OTRS is not: block it at the web server first, or people will use a half-loaded database.');

            if ($this->ask('Type the name of the database to continue') !== $live) {
                $this->components->error('That is not its name. Nothing was changed.');

                return self::FAILURE;
            }

            // A file, not the Maintenance page's switch: that is in the database being replaced.
            $this->call('down');
            $maintenance = MaintenanceMode::settings();

            if (! $this->option('skip-backup')) {
                $safety = $backups->create('otrs:restore', keep: $file);
                $this->components->info('The database as it is now was saved first, as ' . $safety['filename'] . '.');
            }

            $restores->restore($path, DB::connection());

            if ($maintenance['enabled']) {
                MaintenanceMode::save(true, $maintenance['title'], $maintenance['message'], $maintenance['eta'], 'otrs:restore');
            }
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            if (app()->isDownForMaintenance()) {
                $this->line('  This site is still closed. Open it with php artisan up once the database is right.');
            }

            return self::FAILURE;
        }

        AuditLog::record('BACKUP_RESTORED', 'backup', $file, detail: 'Restored from the command line; made ' . $dump['taken'], actor: 'otrs:restore');

        $this->components->info("Restored {$live}.");
        $this->line('  Now run: php artisan migrate   (the backup has the tables as they were that day)');
        $this->line('  Then:    php artisan otrs:check');
        $this->line('  Last:    php artisan up        (this site stays closed until then)');

        return self::SUCCESS;
    }
}
