<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** For participant accounts only: staff keep the longer StaffPasswordPolicy. */
final class ParticipantPasswordPolicy implements ValidationRule
{
    public const MIN_LENGTH = 8;

    public function __construct(private readonly string $emailName)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = mb_strtolower(is_string($value) ? $value : '');

        if (mb_strlen($password) < self::MIN_LENGTH || ! preg_match('/[a-z]/', $password) || ! preg_match('/\d/', $password)) {
            $fail('Password must be at least ' . self::MIN_LENGTH . ' characters long, with both letters and numbers.');
        } elseif (mb_strlen($this->emailName) >= 3 && str_contains($password, mb_strtolower($this->emailName))) {
            $fail('Password must not contain the name in your email address.');
        } elseif (in_array($password, StaffPasswordPolicy::OBVIOUS, true)
            || in_array(substr($password, 0, -1), StaffPasswordPolicy::OBVIOUS, true)) {
            $fail('That password is too common. Please choose something less predictable.');
        }
    }
}
