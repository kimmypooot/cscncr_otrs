<?php

namespace App\Support;

use App\Models\StaffUser;
use App\Services\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Where the courier fee is paid. Kept in `system_settings`, as the certificate signatory is. */
class CourierSettings
{
    private const PREFIX = 'mailed_receipt_';

    public const FIELDS = ['gcash_number', 'account_name', 'courier_fee', 'instructions'];

    /** @return array{gcash_number:string, account_name:string, courier_fee:string, instructions:string} Empty until HRD fills them in. */
    public static function current(): array
    {
        $rows = DB::table('system_settings')
            ->whereIn('setting_key', array_map(fn (string $field): string => self::PREFIX . $field, self::FIELDS))
            ->pluck('setting_value', 'setting_key')
            ->mapWithKeys(fn ($value, $key): array => [Str::after((string) $key, self::PREFIX) => (string) $value]);

        return [
            'gcash_number' => $rows->get('gcash_number', ''),
            'account_name' => $rows->get('account_name', ''),
            'courier_fee'  => $rows->get('courier_fee', ''),
            'instructions' => $rows->get('instructions', ''),
        ];
    }

    /** HRD's switch in Site settings. Off until somebody turns it on. */
    public static function enabled(): bool
    {
        return Schema::hasTable('system_settings')
            && DB::table('system_settings')->where('setting_key', self::PREFIX . 'enabled')->value('setting_value') === '1';
    }

    public static function setEnabled(bool $enabled, StaffUser $actor): void
    {
        DB::table('system_settings')->upsert([[
            'setting_key'   => self::PREFIX . 'enabled',
            'setting_value' => $enabled ? '1' : '0',
            'updated_by'    => mb_substr((string) $actor->username, 0, 64),
            'updated_at'    => now()->format('Y-m-d H:i:s'),
        ]], ['setting_key'], ['setting_value', 'updated_by', 'updated_at']);

        AuditLog::record($enabled ? 'COURIER_TURNED_ON' : 'COURIER_TURNED_OFF', 'system_setting', 'mailed_receipt');
    }

    /**
     * What participants are shown, or null while it is off or there is nowhere to pay.
     *
     * @return array{gcash_number:string, account_name:string, courier_fee:string, instructions:string}|null
     */
    public static function open(): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        $settings = self::current();

        return in_array('', [$settings['gcash_number'], $settings['account_name'], $settings['courier_fee']], true) ? null : $settings;
    }

    /** @param  array<string, string|null>  $values */
    public static function save(array $values, StaffUser $actor): void
    {
        $before = self::current();

        DB::table('system_settings')->upsert(array_map(fn (string $field): array => [
            'setting_key'   => self::PREFIX . $field,
            'setting_value' => trim((string) ($values[$field] ?? '')),
            'updated_by'    => mb_substr((string) $actor->username, 0, 64),
            'updated_at'    => now()->format('Y-m-d H:i:s'),
        ], self::FIELDS), ['setting_key'], ['setting_value', 'updated_by', 'updated_at']);

        AuditLog::recordChange('COURIER_SETTINGS_CHANGED', 'system_setting', 'mailed_receipt', $before, self::current());
    }
}
