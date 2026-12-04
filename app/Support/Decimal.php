<?php

namespace App\Support;

class Decimal
{
    public static function roundHalfUp(string $value, int $precision): string
    {
        $scaled = bcadd($value, '0', $precision + 1);
        $fraction = str_contains($scaled, '.') ? explode('.', $scaled, 2)[1] : '';
        $nextDigit = (int) ($fraction[$precision] ?? '0');
        $rounded = bcadd($scaled, '0', $precision);

        if ($nextDigit >= 5) {
            $unit = $precision === 0 ? '1' : '0.'.str_pad('1', $precision, '0', STR_PAD_LEFT);
            $rounded = bcadd($rounded, $unit, $precision);
        }

        return $precision === 0 ? $rounded : bcadd($rounded, '0', $precision);
    }
}
