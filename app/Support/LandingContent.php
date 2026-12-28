<?php

namespace App\Support;

use App\Models\StaffUser;
use App\Services\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The words and photos of the landing page, by section.
 *
 * What HRD changed is kept in `system_settings`, as JSON; a section never changed
 * shows the original below. Photos are ordinary public files, under names made here.
 */
class LandingContent
{
    public const SECTIONS = ['hero', 'steps', 'links', 'announcements', 'about'];

    /** The icons of the four steps are fixed, so there are always four. */
    public const STEPS = 4;

    public const ICONS = ['receipt', 'calendar', 'file', 'form'];

    /** What the public page keeps in PublicCache. */
    public const CACHED = 'landing';

    private const PREFIX = 'landing_';

    /** @return array<string, array<string, mixed>> */
    public static function current(): array
    {
        $saved = Schema::hasTable('system_settings')
            ? DB::table('system_settings')
                ->whereIn('setting_key', array_map(fn (string $section): string => self::PREFIX . $section, self::SECTIONS))
                ->pluck('setting_value', 'setting_key')
            : collect();

        $content = [];

        foreach (self::originals() as $section => $original) {
            $changed = json_decode((string) $saved->get(self::PREFIX . $section), true);
            $content[$section] = is_array($changed) ? [...$original, ...array_intersect_key($changed, $original)] : $original;
        }

        return $content;
    }

    /** @return list<string> The sections HRD has changed. */
    public static function changed(): array
    {
        return array_values(array_filter(self::SECTIONS, fn (string $section): bool => DB::table('system_settings')
            ->where('setting_key', self::PREFIX . $section)->exists()));
    }

    /** @param  array<string, mixed>  $content  Already validated, with photos as addresses. */
    public static function save(string $section, array $content, StaffUser $actor): void
    {
        $before = self::current();

        DB::table('system_settings')->upsert([[
            'setting_key'   => self::PREFIX . $section,
            'setting_value' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_by'    => mb_substr((string) $actor->username, 0, 64),
            'updated_at'    => now()->format('Y-m-d H:i:s'),
        ]], ['setting_key'], ['setting_value', 'updated_by', 'updated_at']);

        self::changedFrom($before, $section, 'LANDING_PAGE_CHANGED');
    }

    /** Back to the original words and photos. */
    public static function restore(string $section): void
    {
        $before = self::current();
        DB::table('system_settings')->where('setting_key', self::PREFIX . $section)->delete();
        self::changedFrom($before, $section, 'LANDING_PAGE_RESTORED');
    }

    /** @return string The address to show it at. A new one each time, so no browser keeps the old photo. */
    public static function storePhoto(UploadedFile $photo): string
    {
        $extension = match ($photo->getMimeType()) {
            'image/png'  => 'png',
            'image/webp' => 'webp',
            default      => 'jpg',
        };
        $name = Str::lower(Str::random(24)) . '.' . $extension;
        File::ensureDirectoryExists(self::directory());
        $photo->move(self::directory(), $name);

        return self::address() . $name;
    }

    /** The originals are not ours to delete: only what was uploaded here. */
    public static function deletePhoto(string $photo): void
    {
        if (str_starts_with($photo, self::address())) {
            File::delete(self::directory() . '/' . basename($photo));
        }
    }

    /** @return list<string> Every photo a section shows. */
    public static function photosIn(string $section): array
    {
        return self::photosOf(self::current()[$section]);
    }

    /**
     * Remove photos no longer shown, so one put up by mistake is really gone.
     *
     * @param  array<string, array<string, mixed>>  $before
     */
    private static function changedFrom(array $before, string $section, string $action): void
    {
        PublicCache::forget(self::CACHED);
        $after = self::current();
        $shown = array_merge(...array_map(self::photosOf(...), array_values($after)));

        foreach (array_diff(self::photosOf($before[$section]), $shown) as $photo) {
            self::deletePhoto($photo);
        }

        AuditLog::record($action, 'landing_page', $section, $before[$section], $after[$section]);
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    private static function photosOf(array $content): array
    {
        return array_values(array_filter([$content['photo'] ?? null, ...array_column($content['photos'] ?? [], 'src')]));
    }

    private static function directory(): string
    {
        return (string) config('otrs.landing_photos');
    }

    private static function address(): string
    {
        return rtrim(route('home', absolute: false), '/') . '/site-photos/';
    }

    /** @return array<string, array<string, mixed>> */
    private static function originals(): array
    {
        return [
            'hero' => [
                'welcome' => 'Welcome to CSC NCR',
                'title'   => 'Online Training Registration System',
                'text'    => 'Register for CSC NCR trainings, follow your payment, and keep every certificate in one account.',
                'photo'   => rtrim(route('home', absolute: false), '/') . '/assets/csc-ncr-building.jpg',
            ],
            'steps' => [
                'heading' => 'From registration to certificate',
                'text'    => 'Four steps, all online except face to face trainings.',
                'items'   => [
                    ['title' => 'Register', 'text' => 'Choose a schedule and fill in your details once.'],
                    ['title' => 'Pay', 'text' => 'Upload your receipt. Your account shows when it is confirmed.'],
                    ['title' => 'Attend', 'text' => 'Face to face: show your QR code at the venue. Online: scan the code shown in the session and check in.'],
                    ['title' => 'Get your certificate', 'text' => 'View or download it from your account.'],
                ],
                'video_heading' => 'Watch the video tutorial',
                'video_text'    => "A step-by-step walkthrough of the entire process, from selecting a training course to generating your registration slip.\n\nEnsure you have a stable internet connection before starting the registration to avoid data loss.",
            ],
            'links' => [
                'heading' => 'Forms and guides',
                'items'   => [
                    ['icon' => 'receipt', 'title' => 'Upload your proof of payment', 'text' => 'Already paid for an offered training? Send your receipt here.', 'url' => route('my-trainings.index', absolute: false)],
                    ['icon' => 'calendar', 'title' => '2026 L&D Training Calendar', 'text' => 'See every training planned for the year.', 'url' => 'https://drive.google.com/drive/folders/1snos7HsIy5TU5okW_ZU9S09HRZ1F9TdH?usp=drive_link'],
                    ['icon' => 'file', 'title' => 'Letter invites', 'text' => 'Download the invitation for your agency.', 'url' => '/%5BOTRS%5D%20APPROVED-TEMPLATE_Invite-Letter_training.pdf'],
                    ['icon' => 'form', 'title' => 'Agency-Nominated Forms', 'text' => 'For participants nominated by their agency.', 'url' => 'https://docs.google.com/document/d/15MgfHCHgafHdfWouA1jJEZ0UpDz9V1qq/edit?usp=sharing&ouid=104951555359252420233&rtpof=true&sd=true'],
                ],
            ],
            // These two pictures and the one below are the old site's files.
            'announcements' => [
                'heading' => 'Announcements and guidelines',
                'text'    => 'How an agency can request a training, and the package rates.',
                'photos'  => [
                    ['src' => '/assets/img/ncr_guidelines1_rd_daisy.jpg', 'alt' => 'CSC NCR Agency-Requested Trainings: the six steps for requesting a training'],
                    ['src' => '/assets/img/ncr_guidelines2.jpg', 'alt' => 'Trainings offered on request to government agencies, with their package rates'],
                ],
            ],
            'about' => [
                'heading' => 'About CSC NCR',
                'text'    => "The Civil Service Commission (CSC) is the central personnel agency of the Philippine government. CSC NCR is committed to delivering efficient and effective personnel administration services to all government agencies within the National Capital Region.\n\nThrough this Online Training Registration System (OTRS) developed by Information Technology Group (ITG) of the Civil Service Commission Regional Office VIII (CSC RO VIII), we aim to streamline the registration process for our Learning and Development interventions, ensuring that public servants have easier access to professional growth opportunities.",
                'points'  => "Promote morale, efficiency, and integrity in the civil service.\nEnhance the skills and capabilities of government employees.\nAdopt measures to promote responsiveness in public service.",
                'photo'   => '/assets/img/cscncr_main_hrd.jpg',
                'alt'     => 'CSC NCR Human Resource Division',
            ],
        ];
    }
}
