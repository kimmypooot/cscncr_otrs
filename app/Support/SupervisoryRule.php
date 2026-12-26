<?php

namespace App\Support;

/**
 * Which salary grades may take a supervisory course.
 *
 * Off until NCR confirms its own numbers: the ones in csc-tims are Region VIII's.
 */
final class SupervisoryRule
{
    public static function isStarted(): bool
    {
        return self::minimum() !== null || self::assumed() !== null;
    }

    public static function isOn(): bool
    {
        return self::minimum() !== null && self::assumed() !== null && self::minimum() <= self::assumed();
    }

    /** Below this grade a registration is refused. */
    public static function minimum(): ?int
    {
        return self::number('minimum_grade');
    }

    /** From this grade up, no document is asked for. */
    public static function assumed(): ?int
    {
        return self::number('assumed_grade');
    }

    /** "N/A" is not a low grade, so it is never refused; staff decide. */
    public static function refuses(string $grade): bool
    {
        return self::isOn() && ctype_digit($grade) && (int) $grade < self::minimum();
    }

    public static function needsDocument(string $grade): bool
    {
        return self::isOn() && ctype_digit($grade) && (int) $grade >= self::minimum() && (int) $grade < self::assumed();
    }

    private static function number(string $key): ?int
    {
        $value = (string) config('otrs.supervisory.' . $key);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
