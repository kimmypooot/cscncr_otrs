<?php

namespace Tests\Feature;

use App\Services\SecureStorage;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Secure storage path resolution.
 *
 * The property under test is containment: a stored path that has been tampered
 * with, or is simply malformed, must never resolve to a file outside its base
 * directory. The real tree holds 4.2 GB of participants' personal documents, so
 * every test here runs against a temporary root — config('otrs.secure_storage')
 * exists as config precisely so this redirection is possible.
 */
class SecureStorageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/secure_storage_' . getmypid());

        config(['otrs.secure_storage.root' => $this->root]);

        // Guard the guard: if the redirect above ever stops working, fail loudly
        // rather than touching the real participant uploads.
        $this->assertStringNotContainsString(
            'domains/cscncrotrs.com/secure_storage',
            SecureStorage::outputsBaseDir(),
            'Tests must never resolve to the real secure storage tree',
        );
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    private function seedOutput(string $relative, string $contents = 'x'): string
    {
        $path = SecureStorage::outputsBaseDir() . '/' . $relative;
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $contents);

        return $path;
    }

    // ------------------------------------------------------------ resolving

    public function test_a_stored_path_resolves_to_the_real_file(): void
    {
        $this->seedOutput('Records Course/2026-01-01/SANTOS, JUAN/proof.pdf');

        $resolved = SecureStorage::resolveOutputPath(
            'admin/hrd/outputs/Records Course/2026-01-01/SANTOS, JUAN/proof.pdf',
        );

        $this->assertNotNull($resolved);
        $this->assertFileExists($resolved);
    }

    public function test_all_three_legacy_prefixes_are_accepted(): void
    {
        // A reader already inside admin/hrd/ may have stored a shortened prefix.
        $this->seedOutput('T/D/N/f.pdf');

        foreach ([
            'admin/hrd/outputs/T/D/N/f.pdf',
            'hrd/outputs/T/D/N/f.pdf',
            'outputs/T/D/N/f.pdf',
        ] as $stored) {
            $this->assertNotNull(SecureStorage::resolveOutputPath($stored), $stored);
        }
    }

    public function test_a_path_without_a_known_prefix_does_not_resolve(): void
    {
        $this->seedOutput('T/D/N/f.pdf');

        $this->assertNull(SecureStorage::resolveOutputPath('T/D/N/f.pdf'));
        $this->assertNull(SecureStorage::resolveOutputPath('/etc/passwd'));
    }

    public function test_a_missing_file_does_not_resolve(): void
    {
        $this->assertNull(SecureStorage::resolveOutputPath('admin/hrd/outputs/nope.pdf'));
    }

    public function test_empty_and_null_do_not_resolve(): void
    {
        $this->assertNull(SecureStorage::resolveOutputPath(null));
        $this->assertNull(SecureStorage::resolveOutputPath(''));
        $this->assertNull(SecureStorage::resolveOutputPath('admin/hrd/outputs/'));
    }

    // ----------------------------------------------------------- containment

    public function test_traversal_cannot_escape_the_base_directory(): void
    {
        // The file genuinely exists, one level above the base. Resolution must
        // still refuse it.
        $outside = dirname(SecureStorage::outputsBaseDir()) . '/escaped.txt';
        File::ensureDirectoryExists(dirname($outside));
        File::put($outside, 'secret');

        foreach ([
            'admin/hrd/outputs/../escaped.txt',
            'admin/hrd/outputs/a/../../escaped.txt',
            'admin/hrd/outputs/./../escaped.txt',
        ] as $stored) {
            $this->assertNull(SecureStorage::resolveOutputPath($stored), $stored);
        }

        $this->assertFileExists($outside, 'resolution must not delete anything');
    }

    public function test_one_category_cannot_reach_another(): void
    {
        // A certificates path must not resolve through the outputs resolver,
        // even though both live under the same root.
        $this->seedOutput('T/D/N/f.pdf');

        $this->assertNull(
            SecureStorage::resolveCertificatePath('admin/hrd/outputs/T/D/N/f.pdf'),
        );
    }

    public function test_a_sibling_directory_sharing_a_name_prefix_is_not_inside(): void
    {
        // Guards the string-prefix containment check: "<base>_evil" starts with
        // "<base>" as a string but is not inside it.
        $base = SecureStorage::outputsBaseDir();
        $sibling = $base . '_evil';
        File::ensureDirectoryExists($sibling);
        File::put($sibling . '/f.pdf', 'x');

        $this->assertNull(SecureStorage::resolveOutputPath('admin/hrd/outputs/../' . basename($sibling) . '/f.pdf'));

        File::deleteDirectory($sibling);
    }

    // --------------------------------------------------------------- writing

    public function test_a_write_target_creates_its_parent_directories(): void
    {
        $target = SecureStorage::writeTargetForOutput('admin/hrd/outputs/New/2026-02-02/DELA CRUZ, ANA/x.pdf');

        $this->assertDirectoryExists(dirname($target));
        $this->assertFileDoesNotExist($target, 'the target itself is not created');
    }

    public function test_a_write_target_for_a_directory_creates_that_directory(): void
    {
        // dirname() on a trailing-slash path returns the PARENT, so this case
        // is handled explicitly in writeTarget().
        $target = SecureStorage::writeTargetForOutput('admin/hrd/outputs/Dir/Sub/');

        $this->assertDirectoryExists(rtrim($target, '/'));
    }

    public function test_a_backup_write_target_is_reduced_to_a_bare_filename(): void
    {
        // The retired send_email-bkup.php built its path by concatenation with
        // no basename(), so "../../.env" exfiltrated the credentials.
        $target = SecureStorage::writeTargetForBackup('../../.env');

        $this->assertSame(SecureStorage::backupsBaseDir() . '/.env', $target);
        $this->assertStringNotContainsString('..', $target);
    }

    public function test_the_backup_directory_is_not_world_readable(): void
    {
        // A dump holds every participant row and every bcrypt hash.
        $mode = substr(sprintf('%o', fileperms(SecureStorage::backupsBaseDir())), -3);

        $this->assertSame('700', $mode);
    }

    // ------------------------------------------------------------------ mime

    public function test_jfif_is_served_as_jpeg(): void
    {
        // 52 existing proof-of-payment uploads use this extension; without it
        // they fall through to octet-stream and download instead of displaying.
        $this->assertSame('image/jpeg', SecureStorage::mimeTypeFor('/x/y.jfif'));
        $this->assertSame('image/jpeg', SecureStorage::mimeTypeFor('/x/Y.JPG'));
        $this->assertSame('application/pdf', SecureStorage::mimeTypeFor('/x/y.pdf'));
        $this->assertSame('application/octet-stream', SecureStorage::mimeTypeFor('/x/y.exe'));
    }
}
