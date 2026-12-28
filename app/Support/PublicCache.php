<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * What every visitor to the public pages sees, kept for about a minute.
 *
 * The host allows 20 new database connections a second for both OTRS together.
 * With this, Home and Trainings open none, so they are left for registering and
 * checking in. Anything that decides, such as a free slot, must read the
 * database itself.
 *
 * A change made in the old OTRS, or a slot taken, shows when the copy is renewed.
 */
class PublicCache
{
    /** Seconds: renewed after the first, by one visitor and behind the page; never shown after the second. */
    private const KEEP = [45, 75];

    /**
     * @template T of array|bool
     *
     * @param  Closure(): T  $make  Plain values only: the cache does not store objects.
     * @return T
     */
    public static function remember(string $name, Closure $make): mixed
    {
        return Cache::flexible(self::key($name), self::KEEP, $make);
    }

    public static function forget(string $name): void
    {
        Cache::forget(self::key($name));
    }

    private static function key(string $name): string
    {
        return 'public-page:' . $name;
    }
}
