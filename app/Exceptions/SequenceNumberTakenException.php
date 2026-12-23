<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A manually-entered series number collides with another document of the same
 * type and year.
 *
 * Its own exception type so the controller can turn it into a field-level
 * validation error on `sequence_no` rather than a generic failure — the user
 * needs to know which input to change, and a 500 would also roll back a
 * perfectly recoverable situation.
 *
 * The uniq_series constraint remains the real guarantee; this is the friendly
 * path for the overwhelmingly common case where no race is involved.
 */
class SequenceNumberTakenException extends RuntimeException
{
}
