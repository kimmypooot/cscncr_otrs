<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * How many people visited the site, day by day.
 *
 * A visit is one byte added to a file, and the files are added to the table
 * about once a minute. In a rush most visitors are new, and each would
 * otherwise need a database connection only to be counted.
 */
class SiteVisits
{
    /**
     * @param  bool  $count  False for staff, who see the figures without adding to them.
     * @return array{today:int, total:int}|null Null until the table exists.
     */
    public static function record(bool $count = true): ?array
    {
        $day = now('Asia/Manila')->toDateString();

        // Once a day for each browser.
        if ($count && session('visited_on') !== $day) {
            rescue(fn () => self::note($day));
            session(['visited_on' => $day]);
        }

        $saved = PublicCache::remember(self::name($day), function () use ($day): array {
            if (! Schema::hasTable('site_visits')) {
                return [];
            }

            self::save();

            return [
                'today' => (int) DB::table('site_visits')->where('day', $day)->value('visits'),
                'total' => (int) DB::table('site_visits')->sum('visits'),
            ];
        });

        if ($saved === []) {
            return null;
        }

        $waiting = self::waiting();

        return [
            'today' => $saved['today'] + ($waiting[$day] ?? 0),
            'total' => $saved['total'] + array_sum($waiting),
        ];
    }

    /** Adds what is in the files to the table. One request at a time, so nothing is added twice. */
    public static function save(): void
    {
        if (! Schema::hasTable('site_visits')) {
            return;
        }

        Cache::lock('site-visits', 10)->get(function (): void {
            foreach (self::files() as $file) {
                // Moved aside first: a visit noted meanwhile starts a new file. One left by a failure is found next time.
                if (str_ends_with($file, '.count')) {
                    $taken = $file . '-' . Str::random(8);
                    File::move($file, $taken);
                    $file = $taken;
                }

                $day = substr(basename($file), 0, 10);
                clearstatcache(true, $file);
                DB::table('site_visits')->insertOrIgnore(['day' => $day, 'visits' => 0]);
                DB::table('site_visits')->where('day', $day)->increment('visits', (int) filesize($file));
                File::delete($file);
            }
        });

        PublicCache::forget(self::name(now('Asia/Manila')->toDateString()));
    }

    private static function note(string $day): void
    {
        File::ensureDirectoryExists(self::directory(), 0700);
        file_put_contents(self::directory() . '/' . $day . '.count', '.', FILE_APPEND | LOCK_EX);
    }

    /** @return array<string, int> Not in the table yet, by day. */
    private static function waiting(): array
    {
        $waiting = [];
        clearstatcache();

        foreach (self::files() as $file) {
            $day = substr(basename($file), 0, 10);
            // It may have been added to the table since the folder was read.
            $waiting[$day] = ($waiting[$day] ?? 0) + (int) @filesize($file);
        }

        return $waiting;
    }

    /** @return list<string> */
    private static function files(): array
    {
        return glob(self::directory() . '/????-??-??.count*') ?: [];
    }

    private static function directory(): string
    {
        return (string) config('otrs.visits_dir');
    }

    private static function name(string $day): string
    {
        return 'visits-' . $day;
    }
}
