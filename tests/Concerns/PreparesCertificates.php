<?php

namespace Tests\Concerns;

use App\Enums\CertificateSigner;
use App\Models\Participant;
use App\Models\Training;
use App\Services\SecureStorage;
use App\Support\CertificateSignatory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/** What every certificate test needs: throwaway storage, the audit log, and images made without GD. */
trait PreparesCertificates
{
    private string $root;

    protected function prepareCertificateStorage(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('action', 40);
            $table->string('entity_type', 40)->nullable();
            $table->string('entity_id', 64)->nullable();
            $table->string('actor', 64)->nullable();
            $table->string('actor_role', 40)->nullable();
            $table->string('detail', 500)->nullable();
            $table->text('before_json')->nullable();
            $table->text('after_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Never, ever write into the real certificates tree from a test.
        $this->root = storage_path('framework/testing/secure_storage_' . getmypid());
        config(['otrs.secure_storage.root' => $this->root]);

        $this->assertStringNotContainsString(
            'domains/cscncrotrs.com/secure_storage',
            SecureStorage::certificatesBaseDir(),
            'Tests must never resolve to the real secure storage tree',
        );
    }

    protected function removeCertificateStorage(): void
    {
        File::deleteDirectory($this->root);
    }

    /** Artwork, address, and both signatories with a signature: everything issuing asks for. */
    protected function setUpOffice(bool $signature = true): void
    {
        File::ensureDirectoryExists($this->root);
        File::put($this->root . '/background.jpg', (string) base64_decode(self::JPEG));
        config([
            'otrs.certificates.background'     => $this->root . '/background.jpg',
            'otrs.certificates.office_address' => 'Sample Street, Sample City',
        ]);

        $staff = $this->makeStaff(['username' => 'setup', 'email' => 'setup@csc.gov.ph']);
        CertificateSignatory::save(CertificateSigner::Director, 'ANA B. CRUZ', 'Director IV', $signature ? $this->png() : null, $staff);
        CertificateSignatory::save(CertificateSigner::Chief, 'BEN C. DIAZ', 'Chief HRS', $signature ? $this->png() : null, $staff);
    }

    protected function png(int $depth = 8, int $interlace = 0): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('signature.png', $this->rgbaPngBytes($depth, $interlace));
    }

    /** A 1x1 RGBA (colour type 6) PNG, built without GD. */
    protected function rgbaPngBytes(int $depth = 8, int $interlace = 0): string
    {
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data))
            . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', 1, 1, $depth, 6, 0, 0, $interlace))
            . $chunk('IDAT', (string) gzcompress("\x00" . str_repeat("\xff\x00\x00\x80", intdiv($depth, 8))))
            . $chunk('IEND', '');
    }

    protected function training(array $overrides = []): Training
    {
        return Training::forceCreate(array_merge([
            'name'        => 'Records Management Course',
            'start_date'  => '2026-03-02',
            'end_date'    => '2026-03-04',
            'deadline'    => '2026-02-20',
            'location'    => 'Zoom',
            'fee'         => '3,200',
            'mode'        => 'Online',
            'status_trng' => Training::CYCLE_COMPLETED,
            'level'       => 'Technical',
            'slots'       => 5,
            'status'      => 'Inactive',
        ], $overrides));
    }

    protected function participant(array $overrides = []): Participant
    {
        $row = array_fill_keys([
            'fname', 'mname', 'lname', 'email', 'pwd', 'civilstatus', 'mobileno',
            'salary_grade', 'positiontitle', 'position_level', 'employment_status',
            'agency_unit', 'agency_name', 'sector', 'location', 'food_restrictions',
            'agency_address', 'home_address', 'radioPersonal', 'radioCharge',
            'radioCert', 'civil_servant', 'training', 'date_training',
            'status_training', 'status', 'orno', 'ordate', 'collecting_officer',
            'remarks', 'proof_file', 'day1_status', 'day2_status', 'day3_status',
            'day4_status', 'day5_status', 'day1_file', 'day2_file', 'day3_file',
            'day4_file', 'day5_file', 'cert_file', 'timereg',
        ], '');

        return Participant::forceCreate(array_merge($row, [
            'fname'               => 'Juan',
            'mname'               => 'D',
            'lname'               => 'Santos',
            'email'               => 'juan@example.ph',
            'age'                 => 34,
            'agency_name'         => 'Department of Health',
            'training'            => 'Records Management Course',
            'date_training'       => 'March 02-04, 2026',
            'training_start_date' => '2026-03-02',
            'training_end_date'   => '2026-03-04',
            'location'            => 'DOH',
            'status'              => Participant::STATUS_PAID,
            'status_training'     => Participant::TRAINING_COMPLETED,
        ], $overrides));
    }

    /** A 1x1 white JPEG. */
    private const JPEG = '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==';
}
