<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** How many people visited the site, day by day. */
class SiteVisits
{
    /**
     * @param  bool  $count  False for staff, who see the figures without adding to them.
     * @return array{today:int, total:int}|null Null until the table exists.
     */
    public static function record(bool $count = true): ?array
    {
        if (! Schema::hasTable('site_visits')) {
            return null;
        }

        $day = now('Asia/Manila')->toDateString();

        // Once a day for each browser.
        if ($count && session('visited_on') !== $day) {
            DB::table('site_visits')->insertOrIgnore(['day' => $day, 'visits' => 0]);
            DB::table('site_visits')->where('day', $day)->increment('visits');
            session(['visited_on' => $day]);
        }

        return [
            'today' => (int) DB::table('site_visits')->where('day', $day)->value('visits'),
            'total' => (int) DB::table('site_visits')->sum('visits'),
        ];
    }
}
