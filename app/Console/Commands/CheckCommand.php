<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use App\Services\MaintenanceMode;
use App\Support\SupervisoryRule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Run on the live server after each update. Prints no secret, and exits with an error when something must be fixed. */
class CheckCommand extends Command
{
    protected $signature = 'otrs:check';

    protected $description = 'Check that the live site is set up correctly';

    private int $failures = 0;

    public function handle(DatabaseBackupService $backups): int
    {
        $url = (string) config('app.url');

        $this->must('Runs as the live site', app()->isProduction(), 'Set APP_ENV=production.');
        $this->must('Error details are hidden', ! config('app.debug'), 'Set APP_DEBUG=false: visitors would see code and settings.');
        $this->must('Has an application key', filled(config('app.key')), 'APP_KEY is empty. Put back the original one: a new key breaks every QR code already given out.');
        $this->must('Uses https', str_starts_with($url, 'https://'), 'APP_URL must start with https://');
        $this->must('Sign-in cookie is https only', (bool) config('session.secure'), 'Set SESSION_SECURE_COOKIE=true.');

        foreach (['pdo_mysql', 'mbstring', 'zip'] as $extension) {
            $this->must("PHP has {$extension}", extension_loaded($extension), 'Turn it on in the hosting panel.');
        }

        $this->must('Pages are built', is_file(public_path('build/manifest.json')), 'Upload public/build.');
        $this->must('Not using the development server', ! is_file(public_path('hot')), 'Delete public/hot.');

        foreach ([storage_path('framework/views'), storage_path('framework/sessions'), storage_path('logs'), base_path('bootstrap/cache')] as $folder) {
            $this->must('Can write to ' . str_replace(base_path() . DIRECTORY_SEPARATOR, '', $folder), is_writable($folder), 'Check the folder and its permissions.');
        }

        $this->checkFiles($backups);
        $this->checkDatabase();
        $this->checkEmailAndCertificates();

        if ($this->failures > 0) {
            $this->components->error($this->failures . ' thing(s) must be fixed.');

            return self::FAILURE;
        }

        $this->components->info('Everything that must be right is right.');

        return self::SUCCESS;
    }

    private function checkFiles(DatabaseBackupService $backups): void
    {
        // Looked at directly: asking SecureStorage would create a missing folder and hide the mistake.
        $root = realpath((string) config('otrs.secure_storage.root'));
        $this->must('Uploaded files folder exists', $root !== false && is_writable($root), 'OTRS_SECURE_STORAGE points to a folder that is missing or cannot be written to.');

        if ($root === false) {
            return;
        }

        $web = realpath((string) config('otrs.legacy_root')) ?: '';
        $this->must('Uploaded files are out of reach of the web', ! str_starts_with($root . DIRECTORY_SEPARATOR, $web . DIRECTORY_SEPARATOR), 'Move the folder outside public_html.');

        if (is_dir($root . '/' . config('otrs.secure_storage.backups'))) {
            $newest = collect($backups->list())->max('modified');
            $this->should('Backed up in the last 7 days', $newest !== null && $newest >= now()->subDays(7)->getTimestamp(), 'Make one on the Backup page.');
        } else {
            $this->should('Backed up in the last 7 days', false, 'There is no backup yet.');
        }
    }

    private function checkDatabase(): void
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $this->must('Database answers', false, 'Check the DB_ settings.');

            return;
        }

        $this->must('Database answers', true, '');

        $migrator = app('migrator');
        $waiting = $migrator->repositoryExists()
            ? array_diff(array_keys($migrator->getMigrationFiles(database_path('migrations'))), $migrator->getRepository()->getRan())
            : ['all of them'];
        $this->must('Database is up to date', $waiting === [], 'Run php artisan migrate. Waiting: ' . implode(', ', $waiting));

        foreach (['trainings', 'participants', 'users_cscncr', 'audit_log', 'system_settings', 'hrd_documents'] as $table) {
            $this->must("Has the {$table} table", Schema::hasTable($table), 'This belongs to the old OTRS. Is this the right database?');
        }

        if (Schema::hasTable('trainings')) {
            foreach (['pillar', 'allow_late_registration'] as $column) {
                $this->must("Trainings have {$column}", Schema::hasColumn('trainings', $column), 'Run the script for it in the old site’s migrations folder.');
            }
        }

        if (Schema::hasTable('system_settings')) {
            $this->should('Public site is open', ! MaintenanceMode::isEnabled(), 'It is closed on the Maintenance page.');
        }
    }

    private function checkEmailAndCertificates(): void
    {
        $this->must('Sends real email', ! in_array(config('mail.default'), ['log', 'array', null], true), 'Set MAIL_MAILER.');
        $this->must('Email has a sender', filled(config('mail.from.address')) && ! str_ends_with((string) config('mail.from.address'), '@example.com'), 'Set MAIL_FROM_ADDRESS.');

        $background = (string) config('otrs.certificates.background');
        $this->should('Certificates can be issued', $background !== '' && is_readable($background) && filled(config('otrs.certificates.office_address')), 'Set CERTIFICATE_BACKGROUND and CERTIFICATE_OFFICE_ADDRESS.');

        $this->must('Supervisory salary grades make sense', SupervisoryRule::isOn() || ! SupervisoryRule::isStarted(), 'Set both SUPERVISORY_MINIMUM_GRADE and SUPERVISORY_ASSUMED_GRADE, the first not above the second, or neither.');
    }

    private function must(string $label, bool $ok, string $fix): void
    {
        $this->failures += $ok ? 0 : 1;
        $this->show($label, $ok ? '<fg=green>OK</>' : '<fg=red>FIX</>', $ok ? '' : $fix);
    }

    private function should(string $label, bool $ok, string $fix): void
    {
        $this->show($label, $ok ? '<fg=green>OK</>' : '<fg=yellow>LOOK</>', $ok ? '' : $fix);
    }

    private function show(string $label, string $result, string $fix): void
    {
        $this->components->twoColumnDetail($label, $result);

        if ($fix !== '') {
            $this->line('    ' . $fix);
        }
    }
}
