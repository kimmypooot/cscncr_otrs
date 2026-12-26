<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Puts a DatabaseBackupService dump back.
 *
 * Read in PHP: the live host blocks the functions that would run `mysql`. It
 * understands this application's own dumps only, where a statement always ends
 * its line with ";" and a line break inside a value is stored escaped.
 */
class DatabaseRestoreService
{
    private const END = '-- End of backup';

    /**
     * What a dump holds. Refuses one that is cut off, before anything is touched.
     *
     * @return array{taken:string, tables:list<string>, rows:int}
     */
    public function inspect(string $path): array
    {
        $tables = [];
        $rows = 0;
        $taken = 'unknown';
        $last = '';

        foreach ($this->lines($path) as $line) {
            if (str_starts_with($line, 'INSERT INTO ')) {
                $rows++;
            } elseif (preg_match('/^DROP TABLE IF EXISTS `(.+)`;$/', rtrim($line), $m) === 1) {
                $tables[] = str_replace('``', '`', $m[1]);
            } elseif ($rows === 0 && str_starts_with($line, '-- Generated: ')) {
                $taken = trim(substr($line, 14));
            }

            $last = trim($line) !== '' ? trim($line) : $last;
        }

        if ($last !== self::END || $tables === []) {
            throw new RuntimeException('This file is not a complete OTRS backup. Nothing was changed.');
        }

        return ['taken' => $taken, 'tables' => $tables, 'rows' => $rows];
    }

    /** @return list<string> */
    public function tablesIn(Connection $connection): array
    {
        return array_values(array_map(
            fn (object $row): string => (string) current((array) $row),
            $connection->select('SHOW TABLES'),
        ));
    }

    /** Another database on the same server, under the same user. */
    public function connectionTo(string $database): Connection
    {
        config(['database.connections.restore' => ['database' => $database] + config('database.connections.' . config('database.default'))]);
        DB::purge('restore');

        return DB::connection('restore');
    }

    /**
     * Replaces everything in the database with the dump.
     *
     * Tables the dump does not have go too, or the next migration would find them
     * already there. The ones backups leave out on purpose stay.
     */
    public function restore(string $path, Connection $connection): void
    {
        $this->inspect($path);

        $pdo = $connection->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

        foreach (array_diff($this->tablesIn($connection), DatabaseBackupService::EXCLUDED_TABLES) as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '``', $table) . '`');
        }

        // One write to disk per table instead of one per row.
        $pdo->exec('SET autocommit=0');

        $this->run($path, $pdo);

        $pdo->exec('COMMIT');
        $pdo->exec('SET autocommit=1');
    }

    private function run(string $path, PDO $pdo): void
    {
        $statement = '';

        foreach ($this->lines($path) as $number => $line) {
            if ($statement === '' && (trim($line) === '' || str_starts_with($line, '--'))) {
                continue;
            }

            $statement .= $line;

            if (! str_ends_with(rtrim($line), ';')) {
                continue;
            }

            try {
                $pdo->exec($statement);
            } catch (Throwable $e) {
                // Never the statement itself: it can hold somebody's personal details.
                throw new RuntimeException('Stopped at line ' . ($number + 1) . ' of the backup (error ' . $e->getCode() . '). The database is only partly restored.');
            }

            $statement = '';
        }
    }

    /** @return iterable<int, string> */
    private function lines(string $path): iterable
    {
        $handle = @fopen($path, 'rb') ?: throw new RuntimeException('The backup could not be opened.');

        try {
            for ($number = 0; ($line = fgets($handle)) !== false; $number++) {
                yield $number => $line;
            }
        } finally {
            fclose($handle);
        }
    }
}
