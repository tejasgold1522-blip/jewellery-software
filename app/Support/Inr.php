<?php

namespace App\Support;

/** Indian digit grouping: 12345678.5 → "1,23,45,678.50". */
class Inr
{
    public static function format(float|int|string|null $value, int $decimals = 2): string
    {
        $value = (float) $value;
        $sign = $value < 0 ? '-' : '';
        $fixed = number_format(abs($value), $decimals, '.', '');
        [$int, $frac] = array_pad(explode('.', $fixed, 2), 2, '');

        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $int = $rest . ',' . $last3;
        }

        return $sign . $int . ($decimals > 0 ? '.' . $frac : '');
    }
}
