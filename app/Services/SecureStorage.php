<?php

namespace App\Services;

/**
 * Resolves files that live OUTSIDE the web root.
 *
 * Port of the legacy root SecureStorage.php. Covers four categories:
 * participant uploads (proof of payment, training-day outputs), generated
 * certificates, Document Management attachments, and database dumps.
 *
 * ---------------------------------------------------------------------------
 * Why these bytes are not in the web root
 * ---------------------------------------------------------------------------
 *
 * They used to be, at admin/hrd/outputs/ and admin/hrd/certificates/. The only
 * thing between the public internet and a participant's uploaded identity
 * document was knowing a training name, a date and a person's full name — no
 * authentication ran for a direct static-file request. Moving the bytes to a
 * sibling of public_html means no URL reaches them at all; every read must go
 * through an endpoint that checks the session and the per-office ownership.
 *
 * The same reasoning covers database dumps: one dump contains every
 * participant PII row plus every bcrypt hash in users_cscncr.
 *
 * ---------------------------------------------------------------------------
 * The stored paths are deliberately unchanged
 * ---------------------------------------------------------------------------
 *
 * `participants.proof_file`, `.dayN_file` and `.cert_file` still hold the
 * original "admin/hrd/outputs/<Training>/<Date>/<Name>/.../<file>" strings, so
 * existing rows keep working untouched. This class strips that legacy prefix
 * and re-roots the remainder onto the real base directory, with a realpath
 * containment check so a malformed or tampered stored value can never resolve
 * outside its base.
 *
 * ---------------------------------------------------------------------------
 * Notes for maintainers
 * ---------------------------------------------------------------------------
 *
 *  - Static methods, matching the legacy class one-for-one. That is a
 *    deliberate choice for a security-critical file: it should be possible to
 *    diff this against the original and see that the containment logic is the
 *    same, rather than having to reason about a reshaped API.
 *  - Base directories come from config('otrs.secure_storage'), so tests can
 *    redirect them. The real outputs tree is 4.2 GB of personal documents.
 *  - BOTH applications read and write these directories. Do not "tidy" the
 *    layout or the stored path format without changing the legacy app in the
 *    same breath.
 */
final class SecureStorage
{
    /**
     * A reader already inside admin/hrd/ may have stored a path with part of
     * the prefix already stripped, so all three forms are accepted.
     */
    private const OUTPUTS_PREFIXES = [
        'admin/hrd/outputs/',
        'hrd/outputs/',
        'outputs/',
    ];

    private const CERTIFICATES_PREFIXES = [
        'admin/hrd/certificates/',
        'hrd/certificates/',
        'certificates/',
    ];

    /** Document Management attachments: "documents/<document_code>/<file>". */
    private const DOCUMENT_FILE_PREFIXES = [
        'documents/',
    ];

    private const BACKUP_PREFIXES = [
        'db_backup/',
    ];

    // ---------------------------------------------------------------- bases

    public static function outputsBaseDir(): string
    {
        return self::ensureDir(self::base('outputs'));
    }

    public static function certificatesBaseDir(): string
    {
        return self::ensureDir(self::base('certificates'));
    }

    public static function documentFilesBaseDir(): string
    {
        return self::ensureDir(self::base('documents'));
    }

    /**
     * 0700 rather than ensureDir()'s 0755: a database dump is the single most
     * sensitive artefact this application produces, and nothing but the PHP
     * user ever needs to read it.
     */
    public static function backupsBaseDir(): string
    {
        $path = self::base('backups');

        if (! is_dir($path)) {
            mkdir($path, 0700, true);
        }

        return realpath($path) ?: $path;
    }

    private static function base(string $key): string
    {
        return rtrim((string) config('otrs.secure_storage.root'), '/')
            . '/' . trim((string) config('otrs.secure_storage.' . $key), '/');
    }

    private static function ensureDir(string $path): string
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }

        return realpath($path) ?: $path;
    }

    // -------------------------------------------------------------- reading

    /**
     * The real absolute path the bytes live at, or null when the stored value
     * is not an outputs path, does not exist, or would escape the base.
     */
    public static function resolveOutputPath(?string $dbPath): ?string
    {
        return self::resolve($dbPath, self::OUTPUTS_PREFIXES, self::outputsBaseDir());
    }

    public static function resolveCertificatePath(?string $dbPath): ?string
    {
        return self::resolve($dbPath, self::CERTIFICATES_PREFIXES, self::certificatesBaseDir());
    }

    public static function resolveDocumentFilePath(?string $dbPath): ?string
    {
        return self::resolve($dbPath, self::DOCUMENT_FILE_PREFIXES, self::documentFilesBaseDir());
    }

    public static function resolveBackupPath(?string $dbPath): ?string
    {
        return self::resolve($dbPath, self::BACKUP_PREFIXES, self::backupsBaseDir());
    }

    /**
     * @param  list<string>  $prefixes
     */
    private static function resolve(?string $dbPath, array $prefixes, string $baseDir): ?string
    {
        if (empty($dbPath)) {
            return null;
        }

        $dbPath = ltrim(trim($dbPath), '/');
        $relative = null;

        foreach ($prefixes as $prefix) {
            if (str_starts_with($dbPath, $prefix)) {
                $relative = substr($dbPath, strlen($prefix));
                break;
            }
        }

        if ($relative === null || $relative === '') {
            return null;
        }

        $candidate = realpath($baseDir . '/' . $relative);

        if ($candidate === false) {
            return null;
        }

        // Containment: the resolved real path must stay inside the base.
        // Filename cleaning upstream already blocks '..' and separators at
        // write time; this is the last line of defence at read time, and the
        // reason resolution goes through realpath() rather than string work.
        if (! self::within($candidate, $baseDir)) {
            return null;
        }

        return $candidate;
    }

    private static function within(string $candidate, string $baseDir): bool
    {
        $base = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        return str_starts_with($candidate . DIRECTORY_SEPARATOR, $base);
    }

    // -------------------------------------------------------------- writing

    /**
     * Where new bytes should be written for a given stored path, creating
     * parent directories as needed. Unlike the resolve* methods, the file need
     * not already exist.
     */
    public static function writeTargetForOutput(string $dbPath): string
    {
        return self::writeTarget($dbPath, self::OUTPUTS_PREFIXES, self::outputsBaseDir());
    }

    public static function writeTargetForCertificate(string $dbPath): string
    {
        return self::writeTarget($dbPath, self::CERTIFICATES_PREFIXES, self::certificatesBaseDir());
    }

    public static function writeTargetForDocumentFile(string $dbPath): string
    {
        return self::writeTarget($dbPath, self::DOCUMENT_FILE_PREFIXES, self::documentFilesBaseDir());
    }

    public static function writeTargetForBackup(string $filename): string
    {
        return self::backupsBaseDir() . '/' . basename($filename);
    }

    /**
     * @param  list<string>  $prefixes
     */
    private static function writeTarget(string $dbPath, array $prefixes, string $baseDir): string
    {
        $dbPath = ltrim(trim($dbPath), '/');
        $relative = $dbPath;

        foreach ($prefixes as $prefix) {
            if (str_starts_with($dbPath, $prefix)) {
                $relative = substr($dbPath, strlen($prefix));
                break;
            }
        }

        $target = $baseDir . '/' . $relative;

        // Callers may pass a directory, marked by a trailing slash — create
        // that directory itself. dirname() on a trailing-slash path returns its
        // PARENT, not the directory named before the slash, so it cannot be
        // used here.
        $dirToCreate = str_ends_with($target, '/') ? rtrim($target, '/') : dirname($target);

        if (! is_dir($dirToCreate)) {
            mkdir($dirToCreate, 0755, true);
        }

        return $target;
    }

    /** Removes a stored document attachment. A no-op if it does not resolve. */
    public static function deleteDocumentFile(?string $dbPath): void
    {
        $realPath = self::resolveDocumentFilePath($dbPath);

        if ($realPath !== null && is_file($realPath)) {
            @unlink($realPath);
        }
    }

    // -------------------------------------------------------------- backups

    /** @return list<array{name:string,size:int,modified:int}> */
    public static function listBackups(): array
    {
        $base = self::backupsBaseDir();
        $out = [];

        foreach (glob($base . '/*.sql') ?: [] as $path) {
            if (! is_file($path)) {
                continue;
            }

            $out[] = [
                'name'     => basename($path),
                'size'     => (int) filesize($path),
                'modified' => (int) filemtime($path),
            ];
        }

        usort($out, fn (array $a, array $b) => $b['modified'] <=> $a['modified']);

        return $out;
    }

    /** Deletes a backup by bare filename. Returns false if it does not resolve. */
    public static function deleteBackup(string $filename): bool
    {
        $realPath = self::resolveBackupPath('db_backup/' . basename($filename));

        if ($realPath === null || ! is_file($realPath)) {
            return false;
        }

        return @unlink($realPath);
    }

    // ----------------------------------------------------------------- mime

    /**
     * Content-Type for a resolved file, by extension.
     *
     * 'jfif' is a JPEG variant that phone camera apps commonly produce; 52
     * existing proof-of-payment uploads use it and were previously falling
     * through to octet-stream, forcing a download instead of an inline view.
     */
    public static function mimeTypeFor(string $realPath): string
    {
        return match (strtolower(pathinfo($realPath, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg', 'jfif' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }
}
