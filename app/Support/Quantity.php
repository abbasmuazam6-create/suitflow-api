<?php

namespace App\Support;

/**
 * Quantities (metres of fabric, number of suits) are stored as whole
 * thousandths so no floating point is ever used: 12.5 is stored as 12500.
 */
final class Quantity
{
    public const SCALE = 1000;

    /**
     * Parse a request value such as "12", "12.5" or 12.125 into thousandths.
     */
    public static function fromInput(int|float|string $value): int
    {
        $text = is_string($value) ? trim($value) : rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');

        if (! preg_match('/^(\d+)(?:\.(\d{1,3}))?$/', $text, $parts)) {
            return 0;
        }

        $fraction = str_pad($parts[2] ?? '', 3, '0');

        return ((int) $parts[1]) * self::SCALE + (int) $fraction;
    }

    /**
     * "12.5" for 12500 and "5" for 5000.
     */
    public static function format(int $thousandths): string
    {
        $whole = intdiv(abs($thousandths), self::SCALE);
        $fraction = abs($thousandths) % self::SCALE;
        $sign = $thousandths < 0 ? '-' : '';

        if ($fraction === 0) {
            return $sign.$whole;
        }

        return $sign.$whole.'.'.rtrim(str_pad((string) $fraction, 3, '0', STR_PAD_LEFT), '0');
    }

    /**
     * Quantity (thousandths) times a unit amount (minor units), rounded to a
     * whole minor unit.
     */
    public static function times(int $thousandths, int $unitAmount): int
    {
        return intdiv($thousandths * $unitAmount + intdiv(self::SCALE, 2), self::SCALE);
    }
}
