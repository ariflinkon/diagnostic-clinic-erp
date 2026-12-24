<?php

namespace App\Domain;

final class Phone
{
    public static function normal(string $typed): ?string
    {
        $digits = preg_replace('/\D/', '', Digits::en($typed));
        $digits = preg_replace('/^(?:00)?88(?=01)/', '', $digits);
        $digits = strlen($digits) === 10 && $digits[0] === '1' ? "0$digits" : $digits;

        return preg_match('/^01[3-9]\d{8}$/', $digits) ? $digits : null;
    }
}
