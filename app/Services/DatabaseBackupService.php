<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Full database dump, written outside the web root.
 *
 * `mysqldump` is not available: `exec()`, `shell_exec()` and `proc_open()` are
 * all in this host's `disable_functions`, so the dump is assembled in PHP.
 *
 * ---------------------------------------------------------------------------
 * Five things were wrong with the original and must not come back
 * ---------------------------------------------------------------------------
 *
 * 1. THE DUMP WAS EMAILED AS AN ATTACHMENT. One file holds every participant
 *    PII row and every bcrypt hash in `users_cscncr`. It is never attached now
 *    — the notification carries filename, size, row counts and a SHA-256
 *    checksum, nothing else. (It also exceeded Gmail's 25 MB limit, so the send
 *    failed and the UI reported a perfectly good backup as broken.)
 *
 * 2. VALUES WERE INTERPOLATED WITH NO ESCAPING, and NULL became ''. Any
 *    apostrophe broke the file, and every NULL silently changed meaning on
 *    restore. The pre-fix 30 MB dump has 14,902 such lines and is
 *    unrestorable. Values go through PDO::quote() with explicit NULL handling.
 *
 * 3. THE CONNECTION MUST FETCH ASSOCIATIVELY. PDO's default is FETCH_BOTH,
 *    which yields every value twice — once by name, once by position — so the
 *    generated INSERTs carry duplicate `0`/`1` columns and fail to restore.
 *    This is why this class opens its own connection rather than using the
 *    application's.
 *
 * 4. ONLY FOUR TABLES WERE HARD-CODED, silently omitting every newer module.
 *    Tables are discovered from the schema.
 *
 * 5. BACKUP SUCCESS AND NOTIFICATION SUCCESS WERE CONFLATED. They are reported
 *    separately; a mail problem is not a backup problem.
 *
 * ---------------------------------------------------------------------------
 * What this does NOT cover
 * ---------------------------------------------------------------------------
 *
 * Only the database. `../secure_storage/` (4.2 GB of participant uploads and
 * certificates) and `document_qr/` are irreplaceable and need their own
 * file-level backup. A green backup here is not a complete backup.
 *
 * **Verify any change to this class by actually restoring the output**, not by
 * reading it. The failure mode is silent until the day you need it.
 */
class DatabaseBackupService
{
    /** Transient; restoring yesterday's rate-limit counters is pointless. */
    public const EXCLUDED_TABLES = ['rate_limits'];

    public const RETENTION = 10;

    /**
     * Write a dump and return what happened.
     *
     * @param  string|null  $keep  A backup about to be restored, which must not be cleaned up now.
     * @return array{filename:string,path:string,bytes:int,tables:int,rows:array<string,int>,checksum:string}
     */
    public function create(string $actor, ?string $keep = null): array
    {
        $connection = $this->dumpConnection();
        $tables = $this->tables($connection);

        if ($tables === []) {
            throw new RuntimeException('No tables found to back up.');
        }

        $filename = 'OTRS-backup_db-' . date('m-d-Y_His') . '.sql';
        $target = SecureStorage::writeTargetForBackup($filename);

        $handle = fopen($target, 'wb');

        if ($handle === false) {
            throw new RuntimeException('Could not open the backup file for writing.');
        }

        // Outside the web root already, but a dump is the most sensitive
        // artefact this application produces and this is a shared host.
        @chmod($target, 0600);

        $rowCounts = [];

        try {
            $write = static function (string $sql) use ($handle): void {
                if (fwrite($handle, $sql) === false) {
                    throw new RuntimeException('Write to the backup file failed (disk full?).');
                }
            };

            $write("-- OTRS database backup\n");
            $write('-- Generated: ' . date('Y-m-d H:i:s T') . "\n");
            $write('-- Database:  ' . $connection->getDatabaseName() . "\n");
            $write('-- By:        ' . $actor . "\n\n");
            $write("SET NAMES utf8mb4;\n");
            $write("SET FOREIGN_KEY_CHECKS=0;\n");
            $write("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            foreach ($tables as $table) {
                $rowCounts[$table] = $this->dumpTable($connection, $table, $write);
            }

            $write("SET FOREIGN_KEY_CHECKS=1;\n");
            $write("-- End of backup\n");
        } catch (Throwable $e) {
            fclose($handle);
            @unlink($target);

            throw $e;
        }

        fclose($handle);

        $bytes = filesize($target) ?: 0;
        $checksum = hash_file('sha256', $target) ?: 'unavailable';

        $this->prune($keep);

        AuditLog::record('BACKUP_CREATED', 'backup', $filename, after: [
            'bytes'    => $bytes,
            'tables'   => count($rowCounts),
            'rows'     => array_sum($rowCounts),
            'sha256'   => $checksum,
        ], detail: sprintf(
            '%s (%s, %d tables, %d rows)',
            $filename,
            $this->humanBytes($bytes),
            count($rowCounts),
            array_sum($rowCounts),
        ), actor: $actor);

        return [
            'filename' => $filename,
            'path'     => $target,
            'bytes'    => $bytes,
            'tables'   => count($rowCounts),
            'rows'     => $rowCounts,
            'checksum' => $checksum,
        ];
    }

    /**
     * One table: structure, then data.
     *
     * @param  callable(string):void  $write
     * @return int Rows written.
     */
    private function dumpTable(Connection $connection, string $table, callable $write): int
    {
        $pdo = $connection->getPdo();

        // Identifiers come from the schema, never from input, but they are
        // quoted anyway so a table named with a reserved word or a hyphen still
        // produces valid SQL.
        $quoted = '`' . str_replace('`', '``', $table) . '`';

        $create = $this->query($pdo, "SHOW CREATE TABLE {$quoted}")->fetch(PDO::FETCH_ASSOC);

        if (! is_array($create)) {
            throw new RuntimeException("Could not read the structure of {$table}.");
        }

        $write("\n--\n-- Table structure for {$table}\n--\n\n");
        $write("DROP TABLE IF EXISTS {$quoted};\n");
        $write($create['Create Table'] . ";\n\n");
        $write("--\n-- Data for {$table}\n--\n\n");

        // Row at a time. `participants` alone is 21.5 MB and must not be
        // materialised in PHP memory in one go.
        $rows = $this->query($pdo, "SELECT * FROM {$quoted}");
        $count = 0;

        foreach ($rows as $row) {
            $columns = [];
            $values = [];

            foreach ($row as $column => $value) {
                $columns[] = '`' . str_replace('`', '``', (string) $column) . '`';

                // NULL must stay NULL. The original turned every NULL into an
                // empty string, which changes data semantics on restore.
                $values[] = $value === null ? 'NULL' : $pdo->quote((string) $value);
            }

            $write(
                "INSERT INTO {$quoted} (" . implode(', ', $columns) . ') VALUES ('
                . implode(', ', $values) . ");\n"
            );

            $count++;
        }

        $write("\n");

        return $count;
    }

    /**
     * A connection that fetches associatively and does not buffer.
     *
     * FETCH_ASSOC is not a preference — see point 3 in the class docblock. The
     * unbuffered read keeps a 21.5 MB table out of PHP memory.
     */
    private function dumpConnection(): Connection
    {
        $default = (string) config('database.default');
        $name = $default . '::backup';

        if (config('database.connections.' . $name) === null) {
            $config = config('database.connections.' . $default);
            $config['options'] = ($config['options'] ?? []) + [
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
            ];

            config(['database.connections.' . $name => $config]);
        }

        return DB::connection($name);
    }

    /** @return PDOStatement<array<string, mixed>> */
    private function query(PDO $pdo, string $sql): PDOStatement
    {
        return $pdo->query($sql) ?: throw new RuntimeException('The backup could not read the database.');
    }

    /** @return list<string> */
    private function tables(Connection $connection): array
    {
        $tables = [];

        foreach ($this->query($connection->getPdo(), 'SHOW TABLES') as $row) {
            $name = (string) reset($row);

            if ($name !== '' && ! in_array($name, self::EXCLUDED_TABLES, true)) {
                $tables[] = $name;
            }
        }

        sort($tables);

        return $tables;
    }

    /** @return list<array{name:string,size:int,modified:int}> */
    public function list(): array
    {
        return SecureStorage::listBackups();
    }

    /** Drop everything past the retention limit, newest kept. */
    private function prune(?string $keep): void
    {
        try {
            foreach (array_slice($this->list(), self::RETENTION) as $old) {
                if ($old['name'] !== $keep) {
                    SecureStorage::deleteBackup($old['name']);
                }
            }
        } catch (Throwable $e) {
            // Retention is housekeeping. Failing to prune must not fail a
            // backup that was otherwise written successfully.
            Log::warning('[backup] retention prune failed', ['error' => $e->getMessage()]);
        }
    }

    public function humanBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }

        return $bytes >= 1024 ? round($bytes / 1024) . ' KB' : $bytes . ' B';
    }
}
