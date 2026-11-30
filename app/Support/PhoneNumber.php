<?php

namespace App\Support;

/**
 * Phone numbers are stored in one simple form so the same number always
 * matches: an optional leading "+" followed by digits only.
 */
final class PhoneNumber
{
    public static function normalize(string $value): string
    {
        $value = trim($value);
        $plus = str_starts_with($value, '+') ? '+' : '';

        return $plus.preg_replace('/\D+/', '', $value);
    }
}
