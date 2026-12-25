<?php

/**
 * Restore verification for DatabaseBackupService.
 *
 * Run this after ANY change to the backup code:
 *
 *     php scripts/verify-restore.php
 *
 * CLAUDE.md is explicit that a dump must be verified by actually restoring it,
 * not by reading it, because the failure mode is silent until the day you need
 * it. A previous 30 MB dump sat on disk looking fine and was unrestorable; it
 * is still kept, renamed, in ../secure_storage/db_backups_legacy/.
 *
 * ---------------------------------------------------------------------------
 * How it stays safe
 * ---------------------------------------------------------------------------
 *
 * There is no second database to restore into — this account has ALL PRIVILEGES
 * on exactly one schema and cannot CREATE DATABASE. So the dump is restored
 * into the SAME database with every table renamed to a `zz_restoretest_`
 * prefix. No real table is dropped, written or read destructively, and the temp
 * tables are removed at the end. The generated test dump is deleted too.
 *
 * ---------------------------------------------------------------------------
 * Two traps this harness itself fell into — do not reintroduce them
 * ---------------------------------------------------------------------------
 *
 * 1. Splitting the dump on ";\n" glues each table's first INSERT onto the
 *    preceding "-- Data for X" comment block. Skipping chunks that begin with a
 *    comment then drops exactly one row per table, which looks exactly like a
 *    broken dump. Comment LINES are stripped first instead.
 *
 * 2. Renaming identifiers with a blanket str_replace is wrong, because
 *    `collecting_officer` is both a table name AND a column on `participants`.
 *    Renaming it everywhere also renames the column, and the restored table
 *    ends up without it. Only table-position identifiers are rewritten.
 *
 * Both produced convincing false failures. If this script reports a problem,
 * confirm the harness before concluding the dump is broken.
 */

require '/home/u825443799/domains/cscncrotrs.com/public_html/otrs_v2/vendor/autoload.php';
$app = require '/home/u825443799/domains/cscncrotrs.com/public_html/otrs_v2/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Services\DatabaseBackupService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$PREFIX = 'zz_restoretest_';

function cleanup(string $prefix): void
{
    foreach (DB::select('SHOW TABLES') as $row) {
        $cols = (array) $row;
        $name = (string) reset($cols);
        if (str_starts_with($name, $prefix)) {
            DB::statement('DROP TABLE IF EXISTS `' . $name . '`');
        }
    }
}

cleanup($PREFIX);

echo "=== 1. generate a real dump ===\n";
$t0 = microtime(true);
$result = (new DatabaseBackupService)->create('restore-verification');
printf("  %s\n  %s, %d tables, %d rows, %.1fs\n",
    $result['filename'],
    (new DatabaseBackupService)->humanBytes($result['bytes']),
    $result['tables'], array_sum($result['rows']), microtime(true) - $t0);
printf("  sha256 %s\n", substr($result['checksum'], 0, 32));

echo "\n=== 2. structural checks the old dump failed ===\n";
$sql = file_get_contents($result['path']);
$checks = [
    'no duplicate positional columns (FETCH_BOTH bug)' => ! preg_match('/\(`0`|, `0`|`1`, `2`/', $sql),
    'NULLs preserved as NULL, not ""'                  => str_contains($sql, 'NULL)') || str_contains($sql, 'NULL,'),
    'apostrophes present and backslash-escaped'        => str_contains($sql, "\\'"),
    'FOREIGN_KEY_CHECKS re-enabled at the end'         => str_contains($sql, 'SET FOREIGN_KEY_CHECKS=1;'),
    'rate_limits excluded'                             => ! str_contains($sql, 'CREATE TABLE `rate_limits`'),
    'participants included'                            => str_contains($sql, 'CREATE TABLE `participants`'),
];
foreach ($checks as $label => $ok) {
    printf("  [%s] %s\n", $ok ? 'PASS' : 'FAIL', $label);
}

echo "\n=== 3. ACTUALLY RESTORE it (into renamed tables) ===\n";
// Rewrite every identifier so the restore cannot touch a real table.
$tables = [];
foreach (DB::select('SHOW TABLES') as $row) {
    $cols = (array) $row;
    $n = (string) reset($cols);
    if (! str_starts_with($n, $PREFIX)) {
        $tables[] = $n;
    }
}
usort($tables, fn ($a, $b) => strlen($b) <=> strlen($a)); // longest first, avoid partial hits
// Rewrite the identifier ONLY where it sits in table position. A blanket
// str_replace is wrong here: `collecting_officer` is both a table name AND a
// column name on participants, so replacing it everywhere also renames the
// column and the restored table ends up without it.
$renamed = preg_replace_callback(
    '/\b(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO)\s+`([^`]+)`/',
    fn ($m) => $m[1] . ' `' . $PREFIX . $m[2] . '`',
    $sql
);

$pdo = DB::connection()->getPdo();
$statements = 0;
$failed = 0;
$firstError = null;

// Strip comment LINES first. Splitting on ";\n" alone glues each table's first
// INSERT onto the preceding "-- Data for X" block; skipping chunks that begin
// with a comment then silently drops exactly one row per table. That was a bug
// in this harness, not in the dump — the real mysql client handles comments.
$stripped = implode("\n", array_filter(
    explode("\n", $renamed),
    fn ($line) => ! str_starts_with(ltrim($line), '--')
));

foreach (explode(";\n", $stripped) as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '') {
        continue;
    }
    try {
        $pdo->exec($stmt);
        $statements++;
    } catch (Throwable $e) {
        $failed++;
        $firstError ??= substr($e->getMessage(), 0, 300) . "\n     in: " . substr($stmt, 0, 200);
    }
}
printf("  executed %d statements, %d failed\n", $statements, $failed);
if ($firstError) {
    echo "  FIRST ERROR: $firstError\n";
}

echo "\n=== 4. compare restored tables against the originals ===\n";
$mismatch = 0;
foreach ($tables as $t) {
    if ($t === 'rate_limits') {
        continue;
    }
    try {
        $orig = DB::table($t)->count();
        $rest = DB::table($PREFIX . $t)->count();
        // audit_log legitimately grows during this run — the service writes its
        // own BACKUP_CREATED entry after the dump is already closed.
        $ok = $t === 'audit_log' ? ($orig - $rest) >= 0 && ($orig - $rest) <= 3 : $orig === $rest;
        if (! $ok) {
            $mismatch++;
        }
        printf("  [%s] %-28s original %6d  restored %6d\n", $ok ? 'PASS' : 'FAIL', $t, $orig, $rest);
    } catch (Throwable $e) {
        $mismatch++;
        printf("  [FAIL] %-28s %s\n", $t, substr($e->getMessage(), 0, 90));
    }
}

echo "\n=== 5. content spot-check on the riskiest table ===\n";
// participants: latin1, apostrophes in names, NULLable date columns.
$firstId = DB::table('participants')->min('id');
$o = DB::table('participants')->where('id', $firstId)->first();
$r = DB::table($PREFIX . 'participants')->where('id', $firstId)->first();
$same = json_encode($o) === json_encode($r);
printf("  [%s] first participants row identical byte-for-byte\n", $same ? 'PASS' : 'FAIL');
if (! $same) {
    foreach ((array) $o as $k => $v) {
        if (($r->$k ?? null) !== $v) {
            printf("     differs: %s  orig=%s  restored=%s\n", $k, var_export($v, true), var_export($r->$k ?? null, true));
        }
    }
}
$apos = DB::table('participants')->where('lname', 'like', "%'%")->count();
$aposR = DB::table($PREFIX . 'participants')->where('lname', 'like', "%'%")->count();
printf("  [%s] rows with an apostrophe in the surname: %d original / %d restored\n", $apos === $aposR ? 'PASS' : 'FAIL', $apos, $aposR);

$aposRow = DB::table('participants')->where('agency_unit', 'like', "%'%")->orderBy('id')->first();
if ($aposRow) {
    $aposRest = DB::table($PREFIX . 'participants')->where('id', $aposRow->id)->first();
    $aposSame = json_encode($aposRow) === json_encode($aposRest);
    printf("  [%s] row #%d containing an apostrophe (%s) round-trips identically\n",
        $aposSame ? 'PASS' : 'FAIL', $aposRow->id, $aposRow->agency_unit);
    if (! $aposSame) {
        $same = false;
    }
}

$nullOrig = DB::table('trainings')->whereNull('start_date')->count();
$nullRest = DB::table($PREFIX . 'trainings')->whereNull('start_date')->count();
printf("  [%s] NULL start_date preserved: %d original / %d restored\n", $nullOrig === $nullRest ? 'PASS' : 'FAIL', $nullOrig, $nullRest);

echo "\n=== 6. cleanup ===\n";
cleanup($PREFIX);
$left = 0;
foreach (DB::select('SHOW TABLES') as $row) {
    $c = (array) $row;
    if (str_starts_with((string) reset($c), $PREFIX)) {
        $left++;
    }
}
printf("  temp tables remaining: %d\n", $left);
@unlink($result['path']);
printf("  test dump removed: %s\n", is_file($result['path']) ? 'NO' : 'yes');

printf("\n==== VERDICT: %s ====\n", ($failed === 0 && $mismatch === 0 && $same) ? 'RESTORE VERIFIED' : 'RESTORE BROKEN');
