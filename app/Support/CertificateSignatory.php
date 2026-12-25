<?php

namespace App\Support;

use App\Models\StaffUser;
use App\Services\AuditLog;
use App\Services\SecureStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The Regional Director, who signs every certificate: name, title and signature.
 *
 * Kept in `system_settings`, as the maintenance switch is. The signature is a
 * PNG in secure storage, which only HRD can view.
 */
class CertificateSignatory
{
    private const PREFIX = 'certificate_signatory_';

    /** @return array{name: string|null, title: string|null, signature: string|null} `signature` is a real path */
    public static function current(): array
    {
        $rows = self::rows();

        return [
            'name'      => ($rows['name'] ?? '') ?: null,
            'title'     => ($rows['title'] ?? '') ?: null,
            'signature' => SecureStorage::resolveCertificatePath($rows['signature'] ?? null),
        ];
    }

    public static function save(string $name, string $title, ?UploadedFile $signature, StaffUser $actor): void
    {
        $before = self::rows();
        $after = ['name' => trim($name), 'title' => trim($title)];

        if ($signature !== null) {
            // A new file each time, so an earlier signature is never lost.
            $path = 'certificates/signatures/' . Str::lower(Str::random(24)) . '.png';
            $signature->move(dirname(SecureStorage::writeTargetForCertificate($path)), basename($path));
            $after['signature'] = $path;
        }

        $rows = [];

        foreach ($after as $key => $value) {
            $rows[] = [
                'setting_key'   => self::PREFIX . $key,
                'setting_value' => $value,
                'updated_by'    => mb_substr((string) $actor->username, 0, 64),
                'updated_at'    => now()->format('Y-m-d H:i:s'),
            ];
        }

        DB::table('system_settings')->upsert($rows, ['setting_key'], ['setting_value', 'updated_by', 'updated_at']);

        AuditLog::recordChange('CERTIFICATE_SIGNATORY_CHANGED', 'system_setting', 'certificate_signatory', $before, $after);
    }

    /** @return array<string, string> */
    private static function rows(): array
    {
        return DB::table('system_settings')
            ->whereIn('setting_key', [self::PREFIX . 'name', self::PREFIX . 'title', self::PREFIX . 'signature'])
            ->pluck('setting_value', 'setting_key')
            ->mapWithKeys(fn ($value, $key) => [Str::after((string) $key, self::PREFIX) => (string) $value])
            ->all();
    }
}
