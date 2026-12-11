<?php

namespace App\Support;

class PriceAmount
{
    public const DECIMAL_RULE = 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/';

    public static function minor(string $decimal): int
    {
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function decimal(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function display(int $minor): string
    {
        $amount = abs($minor);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) intdiv($amount, 100));

        return ($minor < 0 ? '−' : '').'Rs. '.$whole.'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
