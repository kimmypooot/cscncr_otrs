<?php

namespace App\Http\Controllers;

use App\Services\AuditLog;
use App\Services\DatabaseBackupService;
use App\Services\SecureStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Database backups. HRD only.
 *
 * A dump contains every participant PII row and every bcrypt hash in
 * `users_cscncr`, so there are exactly two ways to touch one — create, and
 * download — both behind the `hrd` middleware, and both audited.
 */
class BackupController extends Controller
{
    public function __construct(private readonly DatabaseBackupService $backups)
    {
    }

    public function index(): Response
    {
        return Inertia::render('backups/Index', [
            'backups' => array_map(fn (array $b): array => [
                'name'     => $b['name'],
                'size'     => $this->backups->humanBytes($b['size']),
                'modified' => date('j M Y, g:ia', $b['modified']),
            ], $this->backups->list()),
            'retention' => DatabaseBackupService::RETENTION,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = (string) ($request->user()->username ?? 'unknown');

        // A dump reads every row in the database. Running several at once is
        // how you turn a backup into an outage.
        if (RateLimiter::tooManyAttempts('backup:' . $actor, 3)) {
            return back()->withErrors([
                'backup' => 'A backup was started very recently. Wait a few minutes before starting another.',
            ]);
        }

        RateLimiter::hit('backup:' . $actor, 600);

        try {
            $result = $this->backups->create($actor);
        } catch (Throwable $e) {
            Log::error('[backup] failed', ['actor' => $actor, 'error' => $e->getMessage()]);

            return back()->withErrors(['backup' => 'The backup failed: ' . $e->getMessage()]);
        }

        /*
         * Backup success and NOTIFICATION success are reported separately.
         * Conflating them is what produced the old "we can't email the file"
         * dialog on a perfectly good backup. The dump itself is never attached
         * to anything — only its metadata and checksum travel.
         */
        return back()->with('status', sprintf(
            '%s written — %s, %d tables, %d rows. SHA-256 %s',
            $result['filename'],
            $this->backups->humanBytes($result['bytes']),
            $result['tables'],
            array_sum($result['rows']),
            substr($result['checksum'], 0, 16) . '…',
        ));
    }

    /**
     * The only read path to a dump.
     *
     * Input is reduced to a bare filename and then resolved through
     * SecureStorage, which applies a realpath containment check. The retired
     * `send_email-bkup.php` built its path as `"db_backup/" . $_POST['file']`
     * with no basename(), so `../../.env` exfiltrated the database credentials
     * and all four Gmail passwords. That is the hole this shape closes.
     */
    public function download(Request $request, string $filename): StreamedResponse
    {
        $filename = basename($filename);

        $realPath = SecureStorage::resolveBackupPath('db_backup/' . $filename);

        abort_if($realPath === null || ! is_file($realPath), 404);

        AuditLog::record('BACKUP_DOWNLOADED', 'backup', $filename, detail: sprintf(
            '%s (%s)',
            $filename,
            $this->backups->humanBytes((int) filesize($realPath)),
        ));

        return response()->streamDownload(
            function () use ($realPath): void {
                readfile($realPath);
            },
            $filename,
            [
                'Content-Type'           => 'application/sql',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
